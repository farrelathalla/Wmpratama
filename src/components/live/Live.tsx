import { Suspense, type ReactNode } from "react";
import ClientOnly from "./ClientOnly";

/**
 * Renders its children in the browser only, from the live collections (src/lib/live.ts).
 *
 * <ClientOnly> makes the static export bail out of this boundary (it reads the search params),
 * so the built HTML holds only the fallback, marked for client rendering: React does not try
 * to hydrate it, it renders the children fresh. The fallback is either
 *   - <div data-wmp-region="name"></div>, which cms/serve.php replaces with the same markup
 *     rendered in PHP from the live data (for search engines and the first paint), or
 *   - a build-time rendering passed as `fallback` (home page sliders).
 */
export default function Live({ region, fallback, children }: { region?: string; fallback?: ReactNode; children: ReactNode }) {
  return (
    <Suspense fallback={fallback ?? <div data-wmp-region={region} />}>
      <ClientOnly />
      {children}
    </Suspense>
  );
}
