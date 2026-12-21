"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import { ArrowRight } from "@/components/Icons";
import ImageViewer from "@/components/sub/ImageViewer";
import SubVisualView from "@/components/sub/SubVisualView";
import { liveData } from "@/lib/live";
import { categoryLabel } from "@/lib/shared";
import Missing from "./Missing";

export default function ProductDetailLive() {
  const { slug } = useParams<{ slug: string }>();
  const { products, hero } = liveData();
  const banner = hero[1] ?? "";
  const p = products.find((x) => x.slug === slug);
  if (!p) return <Missing banner={banner} section="Products" href="/products" />;
  const siblings = products.filter((x) => x.category === p.category).map((x) => ({ label: x.model, href: `/products/${x.slug}` }));
  const related = products.filter((x) => x.category === p.category && x.slug !== p.slug).slice(0, 3);

  return (
    <>
      <SubVisualView banner={banner} section="Products" sectionHref="/products" current={p.model} siblings={siblings} />
      <div className="sub-wrap inner">
        <div className="sub-title"><p className="h" data-reveal>Product</p></div>
        <article className="thumb-wrap" data-reveal>
          <ImageViewer images={p.images} alt={p.model} />
          <div className="thumb-info">
            <span className="badge">{categoryLabel(p.category)}</span>
            <h1>{p.modelNote ? `${p.model} (${p.modelNote})` : p.model}</h1>
            <strong className="type">{p.type}</strong>
            <div className="blocks">
              {p.description.map((d, i) => <p key={i}>{d}</p>)}
              {p.features.length > 0 && (
                <>
                  <h2>KEY FEATURES</h2>
                  <ul>
                    {p.features.map((f, i) => (
                      <li key={i}>{f.title && <b>{f.text ? `${f.title}: ` : f.title}</b>}{f.text}</li>
                    ))}
                  </ul>
                </>
              )}
            </div>
            <Link href="/contact" className="view-btn">Ask About This Product <ArrowRight /></Link>
          </div>
        </article>
        {related.length > 0 && (
          <section className="related">
            <h2 data-reveal>Related Products</h2>
            <ul className="card-grid product-cards">
              {related.map((r) => (
                <li key={r.slug} data-reveal>
                  <Link href={`/products/${r.slug}`}>
                    <span className="img">
                      {/* eslint-disable-next-line @next/next/no-img-element */}
                      <img src={r.images[0]} alt={r.model} loading="lazy" />
                    </span>
                    <strong>{r.model}</strong>
                    <span className="desc">{r.type}</span>
                  </Link>
                </li>
              ))}
            </ul>
          </section>
        )}
      </div>
    </>
  );
}
