// Writes desk/public/licences.txt: whose code travels to the visitor's browser, and under which licence.
import { existsSync, readdirSync, readFileSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const root = dirname(dirname(fileURLToPath(import.meta.url)));
const read = (...path) => readFileSync(join(root, ...path), "utf8");
const textIn = (folder) => {
  const name = readdirSync(folder).find((file) => /^(licen[cs]e|copying)/i.test(file));
  if (name === undefined) throw new Error(`No licence file in ${folder}`);
  return readFileSync(join(folder, name), "utf8").trim();
};

const parts = [];
for (const [where, names] of [
  ["node_modules", ["@php-wasm/web-8-5", "@php-wasm/universal", "@php-wasm/logger", "@php-wasm/progress", "@php-wasm/stream-compression", "@php-wasm/util", "ini", "wasm-feature-detect", "fflate"]],
  ["desk/node_modules", ["@angular/core", "@angular/common", "@angular/forms", "@angular/platform-browser", "@angular/router", "rxjs", "tslib", "@fontsource-variable/libre-franklin", "@fontsource/courier-prime", "@fontsource/lilita-one"]],
]) {
  for (const name of names) {
    const about = JSON.parse(read(where, name, "package.json"));
    parts.push({ name, version: about.version, licence: about.license ?? "see below", text: textIn(join(root, where, name)) });
  }
}
const vendor = join(root, ".cache/pack/app/vendor");
for (const one of JSON.parse(readFileSync(join(vendor, "composer/installed.json"), "utf8")).packages) {
  const folder = join(vendor, one.name);
  if (existsSync(folder)) parts.push({ name: one.name, version: one.version, licence: one.license.join(" or "), text: textIn(folder) });
}

// Many of them share the same words, so each text stands here once, under everybody who uses it.
const texts = new Map();
for (const part of parts) texts.set(part.text, [...(texts.get(part.text) ?? []), part]);
const rule = "=".repeat(100);
writeFileSync(
  join(root, "desk/public/licences.txt"),
  `Hold the Page
Copyright (c) 2026 Ng Chee Pheng. The code written for this project is under the MIT licence:
https://github.com/CheePHeng/HoldThePage

The files under /engine/ contain PHP-WASM by the WordPress Playground contributors, so as a whole they are under the GNU General
Public License, version 2 or later. Their source code: https://github.com/CheePHeng/HoldThePage (folders engine and api) and
https://github.com/WordPress/wordpress-playground (release ${parts[0].version}).

This product includes PHP software, freely available from <http://www.php.net/software/>.

Below is everything else that travels to your browser with this page: ${parts.length} parts.

${[...texts].map(([text, users]) => `${rule}\n${users.map((one) => `${one.name} ${one.version} (${one.licence})`).join("\n")}\n${rule}\n\n${text}\n`).join("\n")}`,
);
console.log(`licences.txt: ${parts.length} parts, ${texts.size} texts`);
