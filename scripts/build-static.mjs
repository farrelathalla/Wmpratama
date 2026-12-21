// Static build for the client's cPanel host (PHP, no Node):
//   1. next build with output "export" -> out/
//   2. out/.htaccess (scripts/htaccess.mjs)
//   3. the admin panel and CMS layer (php/ -> out/admin, out/cms) and the list of editable
//      content (scripts/cms-manifest.mjs -> out/cms/manifest.json)
//   4. the React Server Components payloads (*.txt) move to out/cms/rsc/. The client's host
//      (DomaiNesia) has an nginx front that serves any existing .txt file itself, without
//      reading .htaccess, so a payload left at its public path would skip the admin's edits.
//      Moved away, the public path does not exist, the request reaches Apache, and
//      cms/serve.php reads the payload from cms/rsc/.
//   5. the detail pages of the collections are built once, for the template slug
//      (src/lib/shared.ts TEMPLATE_SLUG); their HTML moves to out/cms/tpl/<kind>.html and
//      cms/serve.php fills it in for each product, service, training or blog post.
import { spawnSync } from "node:child_process";
import { cpSync, existsSync, mkdirSync, readdirSync, renameSync, rmSync, statSync } from "node:fs";
import { dirname, join, relative } from "node:path";

const env = { ...process.env, STATIC_EXPORT: "1" };
const run = (cmd, args) => {
  const r = spawnSync(cmd, args, { stdio: "inherit", env, shell: process.platform === "win32" });
  if (r.status !== 0) process.exit(r.status ?? 1);
};
run("npx", ["next", "build", "--webpack"]);
run("node", ["scripts/htaccess.mjs"]);
cpSync("php", "out", { recursive: true });
run("node", ["scripts/cms-manifest.mjs"]);

const SKIP = new Set(["_next", "admin", "cms", "fonts", "images", "uploads"]);
const walk = (dir) =>
  readdirSync(dir).flatMap((n) => {
    const p = join(dir, n);
    if (statSync(p).isDirectory()) return dir === "out" && SKIP.has(n) ? [] : walk(p);
    return n.endsWith(".txt") ? [p] : [];
  });
const payloads = walk("out");
for (const p of payloads) {
  const to = join("out", "cms", "rsc", relative("out", p));
  mkdirSync(dirname(to), { recursive: true });
  renameSync(p, to);
}
console.log(`out/cms/rsc: ${payloads.length} payloads`);

const TEMPLATE = "wmp-template";
mkdirSync(join("out", "cms", "tpl"), { recursive: true });
for (const kind of ["products", "services", "training", "blog"]) {
  const html = join("out", kind, `${TEMPLATE}.html`);
  if (!existsSync(html)) throw new Error(`missing ${html}: the detail page must be built for "${TEMPLATE}"`);
  renameSync(html, join("out", "cms", "tpl", `${kind}.html`));
  if (!existsSync(join("out", "cms", "rsc", kind, `${TEMPLATE}.txt`))) throw new Error(`missing the ${kind} template payload`);
  rmSync(join("out", kind, TEMPLATE), { recursive: true, force: true }); // only empty folders are left
  if (existsSync(join("out", kind)) && readdirSync(join("out", kind)).length === 0) rmSync(join("out", kind), { recursive: true });
}
console.log("out/cms/tpl: 4 detail templates");
