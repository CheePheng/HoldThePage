import { readdirSync, readFileSync, rmSync } from "node:fs";
import { join } from "node:path";
import { defineConfig } from "vite";
import { forTheBrowser } from "./src/recordings";

const out = join(import.meta.dirname, "../desk/public/engine");

export default defineConfig({
  root: import.meta.dirname,
  base: "/engine/",
  publicDir: false,
  build: {
    target: "esnext",
    outDir: out,
    emptyOutDir: true,
    assetsInlineLimit: 0,
    reportCompressedSize: false,
    chunkSizeWarningLimit: 3000,
    rollupOptions: {
      // PHP's own loader has an eval for a feature that isn't used here.
      checks: { eval: false },
      input: join(import.meta.dirname, "src/engine.ts"),
      // Nothing may import engine.js itself: Safari would then run it a second time, beside the worker that is running it already.
      preserveEntrySignatures: "strict",
      output: { entryFileNames: "engine.js", chunkFileNames: "assets/[name]-[hash].js", assetFileNames: "assets/[name]-[hash][extname]" },
    },
  },
  plugins: [
    {
      name: "recordings-for-the-browser",
      load: (id) => (id.endsWith("/recordings/drafts.json") ? JSON.stringify(forTheBrowser(JSON.parse(readFileSync(id, "utf8")))) : null),
    },
    {
      // PHP's optional extension for languages is never loaded here.
      name: "leave-out-intl",
      closeBundle() {
        for (const file of readdirSync(join(out, "assets"))) if (/^(intl|icu)/.test(file)) rmSync(join(out, "assets", file));
      },
    },
  ],
});
