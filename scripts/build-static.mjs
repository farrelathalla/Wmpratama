// Static build for the client's cPanel host (PHP, no Node):
//   1. next build with output "export" -> out/
//   2. out/.htaccess (scripts/htaccess.mjs)
//   3. the admin panel and CMS layer (php/ -> out/admin, out/cms) and the list of editable
//      content (scripts/cms-manifest.mjs -> out/cms/manifest.json)
import { spawnSync } from "node:child_process";
import { cpSync } from "node:fs";

const env = { ...process.env, STATIC_EXPORT: "1" };
const run = (cmd, args) => {
  const r = spawnSync(cmd, args, { stdio: "inherit", env, shell: process.platform === "win32" });
  if (r.status !== 0) process.exit(r.status ?? 1);
};
run("npx", ["next", "build", "--webpack"]);
run("node", ["scripts/htaccess.mjs"]);
cpSync("php", "out", { recursive: true });
run("node", ["scripts/cms-manifest.mjs"]);
