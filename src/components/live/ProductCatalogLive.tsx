"use client";

import ProductCatalog from "@/components/sub/ProductCatalog";
import { liveData } from "@/lib/live";
import { CATEGORIES, productCard } from "@/lib/shared";

export default function ProductCatalogLive() {
  return <ProductCatalog items={liveData().products.map(productCard)} cats={CATEGORIES} />;
}
