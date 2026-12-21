import type { Metadata } from "next";
import Live from "@/components/live/Live";
import PageDetailLive from "@/components/live/PageDetailLive";
import { detailParams, firstParagraph, TEMPLATE_META, TRAINING_NOTE, training } from "@/lib/content";

type Props = { params: Promise<{ slug: string }> };

export const dynamicParams = false;
export const generateStaticParams = () => detailParams(training);

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params;
  const t = training.find((x) => x.slug === slug);
  return t ? { title: `${t.name} Training`, description: firstParagraph(t) } : TEMPLATE_META;
}

export default function TrainingDetailPage() {
  return <Live region="detail-training"><PageDetailLive kind="training" section="Training" badge="Training" note={TRAINING_NOTE} /></Live>;
}
