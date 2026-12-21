import Link from "next/link";
import { Home } from "@/components/Icons";
import type { NavLink } from "@/lib/shared";
import CrumbMenu from "./CrumbMenu";

export type SubVisualProps = {
  section: string;
  sectionHref: string;
  tagline?: string;
  current: string;
  siblings?: NavLink[];
};

/** The banner and breadcrumb at the top of every inner page. `banner` is the background photo. */
export default function SubVisualView({ banner, section, sectionHref, tagline = "Let's Make Zero Accidents", current, siblings = [] }: SubVisualProps & { banner: string }) {
  return (
    <div className="sub-visual" style={{ backgroundImage: `linear-gradient(rgba(0,0,0,.45), rgba(0,0,0,.45)), url(${banner})` }}>
      <div className="inner vis-txt">
        <p className="vis-tit"><span>{section.toUpperCase()}</span></p>
        <p className="vis-em"><span>{tagline}</span></p>
      </div>
      <nav className="crumb" aria-label="Breadcrumb">
        <div className="inner">
          <Link href="/" aria-label="Home"><Home /></Link>
          <span className="dot" aria-hidden />
          <Link href={sectionHref}>{section.toUpperCase()}</Link>
          <span className="dot" aria-hidden />
          <CrumbMenu current={current} siblings={siblings} />
        </div>
      </nav>
    </div>
  );
}
