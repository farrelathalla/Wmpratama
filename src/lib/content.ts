// Build-time content for server components. Client components must import from
// "@/lib/shared" (types, helpers) and "@/lib/live" (collections as they are now) instead:
// importing this file would bundle src/data/catalog.json into the browser code.
import catalog from "@/data/catalog.json";
import siteData from "@/data/site.json";
import { buildNav, buildSearch, TEMPLATE_SLUG, type GalleryItem, type Page, type Post, type Product } from "./shared";

export * from "./shared";

export const products = catalog.products as Product[];
export const services = catalog.services as Page[];
export const training = catalog.training as Page[];
export const gallery = catalog.gallery as GalleryItem[];
export const posts = catalog.blog as Post[];
export const heroImages = catalog.hero;

export const SITE = siteData.site;
export const ABOUT = siteData.about;
export const HERO_SLIDES = siteData.heroSlides;
/** Shown prominently on the training pages: WMP trains in-house, at the client's site. */
export const TRAINING_NOTE = siteData.trainingNote;

// Built from the catalog for the first render; the header switches to the live collections
// once it is in the browser (see Header).
export const NAV = buildNav(services, training);
export const SEARCH_INDEX = buildSearch({ products, services, training, blog: posts });

/**
 * Detail pages are exported once, for TEMPLATE_SLUG (cms/serve.php fills it in per item).
 * `next dev` has no PHP layer, so it also gets the catalog's own slugs.
 */
export const detailParams = (items: { slug: string }[]) =>
  process.env.STATIC_EXPORT === "1" ? [{ slug: TEMPLATE_SLUG }] : [{ slug: TEMPLATE_SLUG }, ...items.map((i) => ({ slug: i.slug }))];
