"use client";

import Insights, { type InsightItem } from "@/components/home/Insights";
import ProductShowcase from "@/components/home/ProductShowcase";
import WhatWeDo from "@/components/home/WhatWeDo";
import { liveData } from "@/lib/live";
import { CATEGORIES, postInsights, productCard, whatItems } from "@/lib/shared";

// The home page sliders, from the live collections. Their build-time version is the fallback
// in the static HTML (see app/page.tsx).

export function ShowcaseLive() {
  return <ProductShowcase products={liveData().products.map(productCard)} tabs={CATEGORIES} />;
}

export function WhatWeDoLive() {
  const d = liveData();
  return <WhatWeDo items={whatItems(d.services, d.training)} />;
}

/** `gallery` comes from the server page: the gallery is not a collection (its titles are page texts). */
export function InsightsLive({ gallery }: { gallery: InsightItem[] }) {
  return <Insights items={[...postInsights(liveData().blog), ...gallery]} />;
}
