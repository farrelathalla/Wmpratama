// Static build for the client's cPanel host: next build with output "export", then out/.htaccess.
import { spawnSync } from "node:child_process";

const env = { ...process.env, STATIC_EXPORT: "1" };
const run = (cmd, args) => {
  const r = spawnSync(cmd, args, { stdio: "inherit", env, shell: process.platform === "win32" });
  if (r.status !== 0) process.exit(r.status ?? 1);
};
run("npx", ["next", "build", "--webpack"]);
run("node", ["scripts/htaccess.mjs"]);
