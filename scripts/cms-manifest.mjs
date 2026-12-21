// Writes out/cms/manifest.json: every text and photo the admin panel (/admin) may change.
//
// The site is a static export, so the PHP layer in php/cms edits the built pages as they are
// served: a text field is replaced wherever its original value is a whole text node, attribute
// or payload string; a photo is replaced wherever its path appears. This file is the list of
// those originals, grouped the way the client thinks about the site.
import { mkdirSync, readFileSync, readdirSync, statSync, writeFileSync } from "node:fs";
import { join, relative } from "node:path";

const read = (p) => JSON.parse(readFileSync(new URL(p, import.meta.url), "utf8"));
const catalog = read("../src/data/catalog.json");
const data = read("../src/data/site.json");
const OUT = "out";

const CATEGORIES = { portable: "Portable Gas Detector", fixed: "Fixed Gas Detector" };

// Visible labels that are also menu items, badges or page names. A field whose value is one of
// these would rename that UI too, so it is not offered for editing.
const reserved = new Set([
  ...Object.values(CATEGORIES),
  "Products", "Services", "Training", "About Us", "Gallery", "Blog", "Contact", "Product", "Service",
  ...catalog.services.map((s) => s.name),
  ...catalog.training.map((t) => t.name),
  ...catalog.products.map((p) => p.model),
]);

const sections = [];
let current;
const section = (id, group, title, url, extra) => {
  current = { id, group, title, url, fields: [], images: [], ...(extra ? { extra } : {}) };
  sections.push(current);
};
const text = (id, label, value, opts = {}) => {
  if (typeof value !== "string" || value.trim().length < 2 || reserved.has(value)) return;
  current.fields.push({ id, label, value, multiline: value.length > 90, ...opts });
};
const image = (path, label) => {
  if (path && !current.images.some((i) => i.path === path)) current.images.push({ path, label });
};

// Home
section("home-hero", "Home", "Hero slides", "/");
data.heroSlides.forEach((s, i) => {
  text(`hero.${i}.title`, `Slide ${i + 1} title`, s.title);
  text(`hero.${i}.desc`, `Slide ${i + 1} line`, s.desc);
  image(s.image, `Slide ${i + 1} photo`);
});
image(catalog.hero[4], "Inquiry section background");
image(catalog.hero[1], "Banner behind every inner page title");

// Company details
section("company", "Company", "Contact details", "/contact");
const site = data.site;
text("site.address", "Address", site.address);
text("site.phone", "Phone", site.phone, { also: [{ from: site.phoneHref, to: "tel:{tel}" }] });
text("site.whatsapp", "WhatsApp", site.whatsapp, { also: [{ from: site.whatsappHref, to: "https://wa.me/{digits}?text=Halo%20WMPratama%20mohon%20informasinya" }] });
text("site.email", "Email", site.email, { also: [{ from: site.emailHref, to: "mailto:{value}" }] });
text("site.hours", "Working hours", site.hours);
text("site.connect", "Contact invitation", site.connect);
image("/images/brand/logo.webp", "Logo");

// About
section("about", "Company", "About us", "/about");
text("about.history", "History", data.about.history);
text("about.driver", "Service driver", data.about.driver);
text("about.aim", "Aim", data.about.aim);
data.about.pillars.forEach((p, i) => text(`about.pillars.${i}.text`, p.title, p.text));
image(catalog.hero[2], "Team photo (also hero slide 3)");
image("/images/brand/about-illustration.webp", "Illustration");

// Products, services, training and blog posts are collections, edited as a whole in the
// admin panel (Products / Services / Training / Blog); their default content is written to
// out/cms/collections.json below. Only the page texts around them are listed here.
section("training-note", "Training", "In-house trainer note", "/training");
text("trainingNote.label", "Label", data.trainingNote.label);
text("trainingNote.text", "Text", data.trainingNote.text);

// Gallery
section("gallery", "Gallery", "Gallery", "/gallery", "gallery");
catalog.gallery.forEach((g, i) => {
  text(`gallery.${i}.title`, `Item ${i + 1} title`, g.title);
  image(g.image, g.kind === "video" ? `Item ${i + 1} video cover` : `Item ${i + 1} photo`);
});

// The same text in two fields is one replacement on the site: tell the admin.
const byValue = new Map();
for (const s of sections) for (const f of s.fields) byValue.set(f.value, (byValue.get(f.value) ?? 0) + 1);
for (const s of sections) for (const f of s.fields) if (byValue.get(f.value) > 1) f.shared = byValue.get(f.value);

// Photo library: every file under /images, with where it is used.
const usage = new Map();
for (const s of sections) for (const i of s.images) usage.set(i.path, [...(usage.get(i.path) ?? []), `${s.title}: ${i.label}`]);
const walk = (dir) =>
  readdirSync(dir).flatMap((n) => (statSync(join(dir, n)).isDirectory() ? walk(join(dir, n)) : [join(dir, n)]));
const COLLECTION_PHOTOS = /^\/images\/(products|services|training|blog)\//;
const images = walk(join(OUT, "images"))
  .filter((f) => /\.(webp|jpe?g|png|gif|svg)$/i.test(f))
  .map((f) => "/" + relative(OUT, f).split("\\").join("/"))
  .filter((p) => !COLLECTION_PHOTOS.test(p))
  .sort()
  .map((path) => ({ path, usedIn: usage.get(path) ?? [] }));

for (const s of sections) for (const i of s.images) if (!images.some((x) => x.path === i.path)) throw new Error(`missing image ${i.path}`);
const ids = new Set();
for (const s of sections) for (const f of s.fields) {
  if (ids.has(f.id)) throw new Error(`duplicate field id ${f.id}`);
  ids.add(f.id);
}

mkdirSync(join(OUT, "cms"), { recursive: true });
const manifest = { generated: new Date().toISOString(), sections: sections.filter((s) => s.fields.length || s.images.length), images };
writeFileSync(join(OUT, "cms", "manifest.json"), JSON.stringify(manifest, null, 1));
console.log(`out/cms/manifest.json: ${sections.length} sections, ${ids.size} text fields, ${images.length} images`);

// The collections as built: what the website shows until the admin panel changes them.
const pick = (o, keys) => Object.fromEntries(keys.filter((k) => o[k] !== undefined).map((k) => [k, o[k]]));
const collections = {
  hero: catalog.hero,
  products: catalog.products.map((p) => pick(p, ["slug", "category", "model", "modelNote", "type", "description", "features", "images", "oldSlug"])),
  services: catalog.services.map((p) => pick(p, ["slug", "name", "images", "blocks", "oldSlug", "formerSlugs"])),
  training: catalog.training.map((p) => pick(p, ["slug", "name", "images", "blocks", "oldSlug"])),
  blog: catalog.blog.map((p) => pick(p, ["slug", "title", "date", "image", "excerpt", "blocks", "inlineImages", "oldSlug"])),
};
writeFileSync(join(OUT, "cms", "collections.json"), JSON.stringify(collections, null, 1));
console.log(`out/cms/collections.json: ${collections.products.length} products, ${collections.services.length} services, ${collections.training.length} training, ${collections.blog.length} posts`);
