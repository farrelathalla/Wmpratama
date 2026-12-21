import type { Metadata } from "next";
import Live from "@/components/live/Live";
import PageDetailLive from "@/components/live/PageDetailLive";
import { detailParams, firstParagraph, services, TEMPLATE_META } from "@/lib/content";

type Props = { params: Promise<{ slug: string }> };

export const dynamicParams = false;
export const generateStaticParams = () => detailParams(services);

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params;
  const s = services.find((x) => x.slug === slug);
  return s ? { title: s.name, description: firstParagraph(s) } : TEMPLATE_META;
}

export default function ServicePage() {
  return <Live region="detail-services"><PageDetailLive kind="services" section="Services" badge="Service" /></Live>;
}
