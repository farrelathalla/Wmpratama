"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import { ArrowLeft } from "@/components/Icons";
import Blocks from "@/components/sub/Blocks";
import SubVisualView from "@/components/sub/SubVisualView";
import { liveData } from "@/lib/live";
import { dateLabel } from "@/lib/shared";
import Missing from "./Missing";

export default function BlogPostLive() {
  const { slug } = useParams<{ slug: string }>();
  const { blog, hero } = liveData();
  const banner = hero[1] ?? "";
  const post = blog.find((b) => b.slug === slug);
  if (!post) return <Missing banner={banner} section="Blog" href="/blog" />;
  return (
    <>
      <SubVisualView banner={banner} section="Blog" sectionHref="/blog" current={post.title} />
      <article className="sub-wrap inner post">
        <header className="sub-title">
          <time dateTime={post.date} data-reveal>{dateLabel(post.date)}</time>
          <h1 data-reveal>{post.title}</h1>
        </header>
        <div className="post-body" data-reveal>
          {/* eslint-disable-next-line @next/next/no-img-element */}
          {post.image && <img className="post-cover" src={post.image} alt={post.title} />}
          <Blocks blocks={post.blocks} />
          {post.inlineImages.length > 0 && (
            <div className="post-inline">
              {post.inlineImages.map((src) => (
                // eslint-disable-next-line @next/next/no-img-element
                <img key={src} src={src} alt="" loading="lazy" />
              ))}
            </div>
          )}
          <Link href="/blog" className="view-btn"><ArrowLeft /> Back to Blog</Link>
        </div>
      </article>
    </>
  );
}
