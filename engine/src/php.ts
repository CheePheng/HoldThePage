import { getPHPLoaderModule } from "@php-wasm/web-8-5";
import { loadPHPRuntime, PHP, proxyFileSystem, setPhpIniEntries } from "@php-wasm/universal";
import packed from "../../.cache/pack/app.json.gz?url";

type Packed = Record<string, string | { base64: string }>;

/** PHP inside the browser: one instance holds the files and answers requests, the others (the queue workers) share them. */
export class Php {
  private lastProcess = 0;
  private turn: Promise<unknown> = Promise.resolve();

  private constructor(
    private readonly loader: Awaited<ReturnType<typeof getPHPLoaderModule>>,
    private readonly module: WebAssembly.Module,
    private main: PHP,
  ) {}

  static async load(): Promise<Php> {
    const loader = await getPHPLoaderModule();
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
      this.main.writeFile(path, typeof content === "string" ? content : Uint8Array.from(atob(content.base64), (char) => char.charCodeAt(0)));
    }
    for (const folder of ["framework/cache/data", "framework/views", "framework/sessions", "logs"]) this.main.mkdirTree(`/app/storage/${folder}`);
  }

  /** A new PHP process. It isn't started yet. */
  private async process(): Promise<PHP> {
    const id = await loadPHPRuntime(this.loader, {
      debug: false,
      processId: ++this.lastProcess,
      instantiateWasm: (imports: WebAssembly.Imports, receive: (instance: WebAssembly.Instance, module: WebAssembly.Module) => void) => {
        void WebAssembly.instantiate(this.module, imports).then((instance) => receive(instance, this.module));
        return {};
      },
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

  /** Runs one after the other: this instance is one web server process. */
  private inTurn<Value>(work: () => Promise<Value>): Promise<Value> {
    const mine = this.turn.then(work, work);
    this.turn = mine.catch(() => undefined);
    return mine;
  }

  request(method: string, url: string, headers: Record<string, string>, body?: string) {
    return this.inTurn(() =>
      this.main.run({
        scriptPath: "/app/public/index.php",
        relativeUri: url,
        method: method as "GET",
        headers: { host: "desk.test", accept: "application/json", ...headers },
        ...(body === undefined ? {} : { body }),
        $_SERVER: { SCRIPT_NAME: "/index.php", REQUEST_URI: url, DOCUMENT_ROOT: "/app/public" },
      }),
    );
  }

  /** `php artisan <command>` in the same instance, for the scheduled work. */
  async artisan(command: string): Promise<string> {
    const result = await this.inTurn(() =>
      this.main.run({
        code: `<?php require '/app/vendor/autoload.php'; $app = require '/app/bootstrap/app.php';
$kernel = $app->make(Illuminate\\Contracts\\Console\\Kernel::class); $kernel->call(${JSON.stringify(command)}); echo $kernel->output();`,
      }),
    );
    return result.text;
  }
}
