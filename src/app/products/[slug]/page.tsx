import type { Metadata } from "next";
import Live from "@/components/live/Live";
import ProductDetailLive from "@/components/live/ProductDetailLive";
import { detailParams, products, TEMPLATE_META } from "@/lib/content";

type Props = { params: Promise<{ slug: string }> };

export const dynamicParams = false;
export const generateStaticParams = () => detailParams(products);

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params;
  const p = products.find((x) => x.slug === slug);
  return p ? { title: `${p.model} ${p.type}`, description: p.description[0], openGraph: { images: [p.images[0]] } } : TEMPLATE_META;
}

export default function ProductPage() {
  return <Live region="product-detail"><ProductDetailLive /></Live>;
}
