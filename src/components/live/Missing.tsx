import Link from "next/link";
import { ArrowLeft } from "@/components/Icons";
import SubVisualView from "@/components/sub/SubVisualView";

/** An item that is not (or no longer) in the live data. cms/serve.php answers 404 before this shows. */
export default function Missing({ banner, section, href }: { banner: string; section: string; href: string }) {
  return (
    <>
      <SubVisualView banner={banner} section={section} sectionHref={href} current="Not found" />
      <div className="sub-wrap inner">
        <div className="sub-title">
          <h1>Not found</h1>
          <p>This page has been moved or removed.</p>
        </div>
        <Link href={href} className="view-btn"><ArrowLeft /> All {section}</Link>
      </div>
    </>
  );
}
