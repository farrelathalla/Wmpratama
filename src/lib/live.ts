import type { LiveData } from "./shared";

declare global {
  interface Window {
    /** The collections as they are now: /cms/data.php, put in every page's <head> by cms/serve.php. */
    __WMP_DATA__?: LiveData;
  }
}

const EMPTY: LiveData = { products: [], services: [], training: [], blog: [], hero: [] };

/**
 * The live collections. Only call this while rendering components inside <Live> (they are
 * never rendered on the server) or in effects.
 */
export function liveData(): LiveData {
  if (typeof window === "undefined") return EMPTY;
  return window.__WMP_DATA__ ?? EMPTY;
}
