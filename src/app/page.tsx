import Link from "next/link";
import ContactForm from "@/components/ContactForm";
import HeroSlider, { type HeroSlide } from "@/components/home/HeroSlider";
import Insights from "@/components/home/Insights";
import ProductShowcase from "@/components/home/ProductShowcase";
import WhatWeDo from "@/components/home/WhatWeDo";
import { ArrowRight } from "@/components/Icons";
import { InsightsLive, ShowcaseLive, WhatWeDoLive } from "@/components/live/HomeLive";
import Live from "@/components/live/Live";
import { ABOUT, CATEGORIES, gallery, galleryInsights, HERO_SLIDES, heroImages, postInsights, productCard, posts, products, services, SITE, training, whatItems } from "@/lib/content";

const slides: HeroSlide[] = HERO_SLIDES;

export default function HomePage() {
  // The sliders show the live collections (products, services, training, blog). What is built
  // here is only their fallback in the static HTML, replaced as soon as the page runs.
  const galleryItems = galleryInsights(gallery);

  return (
    <div className="home">
      <HeroSlider slides={slides} />
      <Live fallback={<ProductShowcase products={products.map(productCard)} tabs={CATEGORIES} />}><ShowcaseLive /></Live>
      <Live fallback={<WhatWeDo items={whatItems(services, training)} />}><WhatWeDoLive /></Live>

      <section className="sec-who">
        <div className="inner">
          <div className="sec-tit">
            <h2 data-reveal>WHO WE ARE</h2>
            <p data-reveal>{SITE.name} (WMP)<br />{ABOUT.aim}</p>
            <Link href="/about" className="view-btn dark" data-reveal>Detail View <ArrowRight /></Link>
          </div>
          <ul className="list" data-reveal>
            {ABOUT.pillars.map((p) => (
              <li key={p.title}>
                <Link href="/about">
                  <strong>{p.title}</strong>
                  <span>{p.text}</span>
                </Link>
              </li>
            ))}
          </ul>
        </div>
      </section>

      <Live fallback={<Insights items={[...postInsights(posts), ...galleryItems]} />}><InsightsLive gallery={galleryItems} /></Live>

      <section className="sec-contact" style={{ backgroundImage: `linear-gradient(rgba(0,0,0,.76), rgba(0,0,0,.76)), url(${heroImages[4]})` }}>
        <div className="inner">
          <div className="sec-tit center">
            <span data-reveal>INQUIRY</span>
            <h2 data-reveal>Let&rsquo;s Make Zero Accidents</h2>
            <p data-reveal>{SITE.connect}</p>
          </div>
          <div className="form-wrap" data-reveal><ContactForm /></div>
        </div>
      </section>
    </div>
  );
}
