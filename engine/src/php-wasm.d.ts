declare module "@php-wasm/web-8-5" {
  import type { PHPLoaderModule } from "@php-wasm/universal";
  /** The fast build where the browser can pause WebAssembly by itself (JSPI), the larger one elsewhere. */
  export function getPHPLoaderModule(): Promise<PHPLoaderModule>;
}
