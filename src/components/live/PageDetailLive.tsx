"use client";

import { useParams } from "next/navigation";
import DetailPage from "@/components/sub/DetailPage";
import type { Note } from "@/components/sub/TrainerNote";
import { liveData } from "@/lib/live";
import Missing from "./Missing";

type Props = { kind: "services" | "training"; section: string; badge: string; note?: Note };

export default function PageDetailLive({ kind, section, badge, note }: Props) {
  const { slug } = useParams<{ slug: string }>();
  const data = liveData();
  const pages = data[kind];
  const banner = data.hero[1] ?? "";
  const page = pages.find((p) => p.slug === slug);
  if (!page) return <Missing banner={banner} section={section} href={`/${kind}`} />;
  return (
    <DetailPage
      page={page}
      banner={banner}
      section={section}
      sectionHref={`/${kind}`}
      badge={badge}
      note={note}
      siblings={pages.map((p) => ({ label: p.name, href: `/${kind}/${p.slug}` }))}
      related={pages.filter((p) => p.slug !== slug).map((p) => ({ ...p, href: `/${kind}/${p.slug}` }))}
    />
  );
}
