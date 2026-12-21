"use client";

import IndexPage from "@/components/sub/IndexPage";
import type { Note } from "@/components/sub/TrainerNote";
import { liveData } from "@/lib/live";

type Props = { kind: "services" | "training"; section: string; title: string; intro: string; note?: Note };

export default function PageIndexLive({ kind, section, title, intro, note }: Props) {
  const data = liveData();
  const pages = data[kind];
  return (
    <IndexPage
      banner={data.hero[1] ?? ""}
      section={section}
      href={`/${kind}`}
      title={title}
      intro={intro}
      note={note}
      pages={pages}
      siblings={pages.map((p) => ({ label: p.name, href: `/${kind}/${p.slug}` }))}
    />
  );
}
