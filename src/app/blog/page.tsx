import type { Metadata } from "next";
import BlogListLive from "@/components/live/BlogListLive";
import Live from "@/components/live/Live";

export const metadata: Metadata = { title: "Blog", description: "Articles about gas safety from WMP." };

export default function BlogPage() {
  return <Live region="blog-list"><BlogListLive /></Live>;
}
