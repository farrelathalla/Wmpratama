"use client";

import Link from "next/link";
import SubVisualView from "@/components/sub/SubVisualView";
import { liveData } from "@/lib/live";
import { dateLabel } from "@/lib/shared";

export default function BlogListLive() {
  const { blog, hero } = liveData();
  return (
    <>
      <SubVisualView banner={hero[1] ?? ""} section="Blog" sectionHref="/blog" current="Blog" />
      <div className="sub-wrap inner">
        <div className="sub-title">
          <h1 data-reveal>Blog</h1>
          <p data-reveal>Read The Latest Articles from Our Blog Post</p>
        </div>
        <p className="total-line">Total <b>{blog.length}</b></p>
        <ul className="blog-grid">
          {blog.map((b) => (
            <li key={b.slug} data-reveal>
              <Link href={`/blog/${b.slug}`}>
                <span className="img">
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img src={b.image} alt="" loading="lazy" />
                </span>
                <span className="body">
                  <time dateTime={b.date}>{dateLabel(b.date)}</time>
                  <strong>{b.title}</strong>
                  <span className="desc">{b.excerpt}</span>
                </span>
              </Link>
            </li>
          ))}
        </ul>
      </div>
    </>
  );
}
