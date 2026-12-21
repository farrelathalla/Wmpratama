import type { Metadata } from "next";
import BlogPostLive from "@/components/live/BlogPostLive";
import Live from "@/components/live/Live";
import { detailParams, posts, TEMPLATE_META } from "@/lib/content";

type Props = { params: Promise<{ slug: string }> };

export const dynamicParams = false;
export const generateStaticParams = () => detailParams(posts);

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params;
  const b = posts.find((x) => x.slug === slug);
  return b ? { title: b.title, description: b.excerpt, openGraph: { images: [b.image] } } : TEMPLATE_META;
}

export default function BlogPostPage() {
  return <Live region="blog-post"><BlogPostLive /></Live>;
}
