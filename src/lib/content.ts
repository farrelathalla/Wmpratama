import catalog from "@/data/catalog.json";
import siteData from "@/data/site.json";

export type Block = { type: string; text?: string; items?: string[] };
export type Product = (typeof catalog.products)[number];
export type Page = Omit<(typeof catalog.services)[number], "blocks"> & { blocks: Block[] };
export type GalleryItem = { title: string; kind: string; image: string; youtube?: string };
export type NavLink = { label: string; href: string };
export type NavItem = NavLink & { children?: NavLink[] };
export type SearchEntry = { title: string; meta: string; href: string };

export const products = catalog.products;
export const services = catalog.services as Page[];
export const training = catalog.training as Page[];
export const gallery = catalog.gallery as GalleryItem[];
export const posts = catalog.blog;
export const heroImages = catalog.hero;

export const CATEGORIES = [
  { id: "portable", label: "Portable Gas Detector" },
  { id: "fixed", label: "Fixed Gas Detector" },
] as const;

export const categoryLabel = (id: string) =>
  CATEGORIES.find((c) => c.id === id)?.label ?? "Product";

export const SITE = siteData.site;
export const ABOUT = siteData.about;
export const HERO_SLIDES = siteData.heroSlides;
/** Shown prominently on the training pages: WMP trains in-house, at the client's site. */
export const TRAINING_NOTE = siteData.trainingNote;

export const NAV: NavItem[] = [
  {
    label: "Products",
    href: "/products",
    children: CATEGORIES.map((c) => ({ label: c.label, href: `/products?category=${c.id}` })),
  },
  {
    label: "Services",
    href: "/services",
    children: services.map((s) => ({ label: s.name, href: `/services/${s.slug}` })),
  },
  {
    label: "Training",
    href: "/training",
    children: training.map((t) => ({ label: t.name, href: `/training/${t.slug}` })),
  },
  { label: "About Us", href: "/about" },
  { label: "Gallery", href: "/gallery" },
  { label: "Blog", href: "/blog" },
  { label: "Contact", href: "/contact" },
];

export const SEARCH_INDEX: SearchEntry[] = [
  ...products.map((p) => ({
    title: p.model,
    meta: `${p.type} · ${categoryLabel(p.category)}`,
    href: `/products/${p.slug}`,
  })),
  ...services.map((s) => ({ title: s.name, meta: "Service", href: `/services/${s.slug}` })),
  ...training.map((t) => ({ title: t.name, meta: "Training", href: `/training/${t.slug}` })),
  ...posts.map((b) => ({ title: b.title, meta: "Blog", href: `/blog/${b.slug}` })),
];

export const firstParagraph = (page: Page) =>
  page.blocks.find((b) => b.type === "p" && (b.text?.length ?? 0) > 60)?.text ?? "";
