import { getPHPLoaderModule } from "@php-wasm/web-8-5";
import { loadPHPRuntime, PHP, type PHPResponse, type PHPRunOptions, proxyFileSystem, setPhpIniEntries } from "@php-wasm/universal";
import packed from "../../.cache/pack/app.json.gz?url";
import { fromBase64 } from "./base64";
import { Turn } from "./turn";

type Packed = Record<string, string | { base64: string }>;

/** PHP-WASM leaves two files open after every request. With 4,096 of them it answers nothing any more, so another PHP takes over in time. */
const REQUESTS = 1000;

/** PHP inside the browser: one instance holds the files and answers requests, the others (the queue workers) share them. */
export class Php {
  readonly turn = new Turn();
  private lastProcess = 0;
  /** Whoever answers requests now, when `main` has answered as many as it may. It isn't there earlier, because every PHP takes 77 MB. */
  private successor?: PHP;
  private answered = 0;

  private constructor(
    private readonly loader: Awaited<ReturnType<typeof getPHPLoaderModule>>,
    private readonly module: WebAssembly.Module,
    private main: PHP,
  ) {}

  static async load(): Promise<Php> {
    const loader = await getPHPLoaderModule().catch((error: unknown) => {
      throw new Error("PHP didn’t load.", { cause: error });
    });
    // Compiled once, used by every process.
    const module = await WebAssembly.compileStreaming(fetch(loader.dependencyFilename));
    const php = new Php(loader, module, undefined as unknown as PHP);
    php.main = await php.process();
    return php;
  }

  static async unpack(): Promise<Packed> {
    const file = await fetch(packed);
    if (!file.ok || file.body === null) throw new Error(`The app didn't load (${file.status}).`);
    // A server may already have unpacked it on the way.
    const isPacked = file.headers.get("content-encoding") === null;
    return new Response(isPacked ? file.body.pipeThrough(new DecompressionStream("gzip")) : file.body).json() as Promise<Packed>;
  }

  /** Puts the app's files in place. */
  write(files: Packed): void {
    const known = new Set<string>();
    for (const [name, content] of Object.entries(files)) {
      const path = `/app/${name}`;
      const folder = path.slice(0, path.lastIndexOf("/"));
      if (!known.has(folder)) {
        this.main.mkdirTree(folder);
        known.add(folder);
      }
      this.main.writeFile(path, typeof content === "string" ? content : fromBase64(content.base64));
    }
    for (const folder of ["framework/cache/data", "framework/views", "framework/sessions", "logs"]) this.main.mkdirTree(`/app/storage/${folder}`);
  }

  /** A new PHP process. It isn't started yet. */
  private async process(): Promise<PHP> {
    // Nobody tells the loader when WebAssembly can't start, for example without enough memory. It would wait for ever.
    const id = await new Promise<number>((resolve, reject) => {
      loadPHPRuntime(this.loader, {
        debug: false,
        processId: ++this.lastProcess,
        instantiateWasm: (imports: WebAssembly.Imports, receive: (instance: WebAssembly.Instance, module: WebAssembly.Module) => void) => {
          WebAssembly.instantiate(this.module, imports).then((instance) => receive(instance, this.module)).catch(reject);
          return {};
        },
      }).then(resolve, reject);
    });
    const php = new PHP(id);
    // There are no other programs to start in here. Without this, the console looks for the terminal's size and stops.
    await setPhpIniEntries(php, { disable_functions: "proc_open,popen,shell_exec,exec,passthru,system", memory_limit: "128M" });
    return php;
  }

  async worker(): Promise<PHP> {
    const php = await this.process();
    php.mkdir("/app");
    await proxyFileSystem(this.main, php, ["/app"]);
    return php;
  }

  private async run(what: PHPRunOptions): Promise<PHPResponse> {
    await this.turn.take("request");
    try {
      if (++this.answered % REQUESTS === 0) {
        this.successor?.exit();
        // Without the memory for one more, `main` goes on.
        this.successor = await this.worker().catch(() => undefined);
      }
      return await (this.successor ?? this.main).run(what);
    } finally {
      this.turn.give();
    }
  }

  request(method: string, url: string, headers: Record<string, string>, body?: string): Promise<PHPResponse> {
    return this.run({
      scriptPath: "/app/public/index.php",
      relativeUri: url,
      method: method as "GET",
      headers: { host: "desk.test", accept: "application/json", ...headers },
      ...(body === undefined ? {} : { body: new TextEncoder().encode(body) }),
      $_SERVER: { SCRIPT_NAME: "/index.php", REQUEST_URI: url, DOCUMENT_ROOT: "/app/public" },
    });
  }

  /** `php artisan <command>` in the same instance, for the scheduled work. */
  async artisan(command: string): Promise<string> {
    const result = await this.run({
      code: `<?php require '/app/vendor/autoload.php'; $app = require '/app/bootstrap/app.php';
$kernel = $app->make(Illuminate\\Contracts\\Console\\Kernel::class); $kernel->call(${JSON.stringify(command)}); echo $kernel->output();`,
    });
    return result.text;
  }
}
