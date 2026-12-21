import type { Metadata } from "next";
import Live from "@/components/live/Live";
import ProductCatalogLive from "@/components/live/ProductCatalogLive";
import SubVisual from "@/components/sub/SubVisual";
import { CATEGORIES } from "@/lib/content";

export const metadata: Metadata = {
  title: "Products",
  description: "Portable and fixed gas detectors from SENKO, available from Winarto Mitra Pratama.",
};

export default function ProductsPage() {
  return (
    <>
      <SubVisual section="Products" sectionHref="/products" current="All Products" siblings={CATEGORIES.map((c) => ({ label: c.label, href: `/products?category=${c.id}` }))} />
      <div className="sub-wrap">
        <div className="sub-title inner">
          <h1 data-reveal>Product</h1>
          <p data-reveal>We are Offering Competitive Prices for Our Clients</p>
        </div>
        <Live region="products-catalog"><ProductCatalogLive /></Live>
      </div>
    </>
  );
}
