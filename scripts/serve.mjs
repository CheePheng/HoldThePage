// Serves the built dashboard like the real host does: the same headers, from desk/public/_headers.
import { existsSync, readFileSync, statSync } from "node:fs";
import { createServer } from "node:http";
import { extname, join, normalize } from "node:path";

const root = join(import.meta.dirname, "../desk/dist/desk/browser");
const TYPES = { ".html": "text/html; charset=utf-8", ".js": "text/javascript", ".css": "text/css", ".svg": "image/svg+xml", ".wasm": "application/wasm", ".woff2": "font/woff2", ".webp": "image/webp", ".json": "application/json", ".gz": "application/gzip" };

function rules() {
  const all = [];
  for (const line of readFileSync(join(root, "_headers"), "utf8").split("\n")) {
    if (/^\S/.test(line)) all.push({ pattern: new RegExp(`^${line.trim().replaceAll("*", ".*")}$`), headers: {} });
    else if (line.includes(":")) all.at(-1).headers[line.slice(0, line.indexOf(":")).trim()] = line.slice(line.indexOf(":") + 1).trim();
  }
  return all;
}

/** Resolves with the address and a way to stop. Without a port it takes any that is free. */
export function serve(port = 0) {
  const headers = rules();
  const server = createServer((request, response) => {
    const path = new URL(request.url, "http://localhost").pathname;
    let file = join(root, normalize(path));
    if (!file.startsWith(root) || !existsSync(file) || statSync(file).isDirectory()) file = join(root, "index.html");
    if (extname(path) !== "" && file.endsWith("index.html") && path !== "/index.html") {
      response.writeHead(404).end();
      return;
    }
    const extra = Object.assign({}, ...headers.filter((rule) => rule.pattern.test(path)).map((rule) => rule.headers));
    response.writeHead(200, { "content-type": TYPES[extname(file)] ?? "application/octet-stream", ...extra });
    response.end(readFileSync(file));
  });
  return new Promise((resolve) => server.listen(port, "127.0.0.1", () => resolve({ url: `http://localhost:${server.address().port}`, stop: () => server.close() })));
}

if (process.argv[1] === import.meta.filename) console.log((await serve(Number(process.argv[2] ?? 4300))).url);
