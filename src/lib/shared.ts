// Types and pure helpers shared by server pages and client components. Nothing here imports
// src/data/*.json, so client components can use it without bundling the catalog.
//
// Products, services, training and blog posts are "collections": the admin panel adds, edits
// and removes them on the live server, so client components read them from the live data
// (window.__WMP_DATA__, see src/lib/live.ts), not from the build.

export type Block = { type: string; text?: string; items?: string[] };
export type Feature = { title: string; text: string };
export type Product = {
  slug: string;
  category: string;
  model: string;
  modelNote?: string;
  type: string;
  description: string[];
  features: Feature[];
  images: string[];
};
export type Page = { slug: string; name: string; images: string[]; blocks: Block[] };
export type Post = { slug: string; title: string; date: string; image: string; excerpt: string; blocks: Block[]; inlineImages: string[] };
export type LiveData = { products: Product[]; services: Page[]; training: Page[]; blog: Post[]; hero: string[] };

export type GalleryItem = { title: string; kind: string; image: string; youtube?: string };
export type NavLink = { label: string; href: string };
export type NavItem = NavLink & { children?: NavLink[] };
export type SearchEntry = { title: string; meta: string; href: string };

/**
 * The slug the detail pages are built for. The static export holds one page per collection
 * (/products/wmp-template ...); cms/serve.php serves it for every item, with this slug and the
 * __WMP_*__ metadata tokens replaced by the item's own values.
 */
export const TEMPLATE_SLUG = "wmp-template";
export const TEMPLATE_META = {
  title: "__WMP_TITLE__",
  description: "__WMP_DESC__",
  openGraph: { images: ["/__WMP_IMAGE__"] },
};

export const CATEGORIES = [
  { id: "portable", label: "Portable Gas Detector" },
  { id: "fixed", label: "Fixed Gas Detector" },
] as const;

export const categoryLabel = (id: string) => CATEGORIES.find((c) => c.id === id)?.label ?? "Product";

export const firstParagraph = (page: { blocks: Block[] }) =>
  page.blocks.find((b) => b.type === "p" && (b.text?.length ?? 0) > 60)?.text ?? "";

const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];

/** "2022-06-23" -> "Jun 23rd, 2022" (the old site's format). */
export function dateLabel(iso: string): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso);
  if (!m) return iso;
  const d = Number(m[3]);
  const suffix = d % 100 >= 11 && d % 100 <= 13 ? "th" : ["th", "st", "nd", "rd"][d % 10] ?? "th";
  return `${MONTHS[Number(m[2]) - 1] ?? ""} ${d}${suffix}, ${m[1]}`;
}

export function buildNav(services: Page[], training: Page[]): NavItem[] {
  return [
    {
      label: "Products",
      href: "/products",
      children: CATEGORIES.map((c) => ({ label: c.label, href: `/products?category=${c.id}` })),
    },
    { label: "Services", href: "/services", children: services.map((s) => ({ label: s.name, href: `/services/${s.slug}` })) },
    { label: "Training", href: "/training", children: training.map((t) => ({ label: t.name, href: `/training/${t.slug}` })) },
    { label: "About Us", href: "/about" },
    { label: "Gallery", href: "/gallery" },
    { label: "Blog", href: "/blog" },
    { label: "Contact", href: "/contact" },
  ];
}

export function buildSearch(d: Pick<LiveData, "products" | "services" | "training" | "blog">): SearchEntry[] {
  return [
    ...d.products.map((p) => ({ title: p.model, meta: `${p.type} · ${categoryLabel(p.category)}`, href: `/products/${p.slug}` })),
    ...d.services.map((s) => ({ title: s.name, meta: "Service", href: `/services/${s.slug}` })),
    ...d.training.map((t) => ({ title: t.name, meta: "Training", href: `/training/${t.slug}` })),
    ...d.blog.map((b) => ({ title: b.title, meta: "Blog", href: `/blog/${b.slug}` })),
  ];
}

// Card data for the lists, the same on the server (home fallbacks) and in the browser.
export const productCard = (p: Product) => ({
  slug: p.slug,
  model: p.model,
  type: p.type,
  category: p.category,
  categoryLabel: categoryLabel(p.category),
  image: p.images[0] ?? "",
  blurb: p.description[0] ?? "",
});

export const whatItems = (services: Page[], training: Page[]) => [
  ...services.map((s) => ({ title: s.name, text: firstParagraph(s), image: s.images[0] ?? "", href: `/services/${s.slug}` })),
  ...training.map((t) => ({ title: `${t.name} Training`, text: firstParagraph(t), image: t.images[0] ?? "", href: `/training/${t.slug}` })),
];

export const postInsights = (posts: Post[]) =>
  posts.map((b) => ({ title: b.title, text: b.excerpt, meta: dateLabel(b.date), image: b.image, href: `/blog/${b.slug}` }));

export const galleryInsights = (gallery: GalleryItem[]) =>
  gallery.map((g) => ({
    title: g.title,
    text: g.kind === "video" ? "Watch this training video from WMP." : "Documentation from WMP safety training.",
    meta: g.kind === "video" ? "Video" : "Gallery",
    image: g.image,
    href: "/gallery",
  }));
