import { heroImages } from "@/lib/content";
import SubVisualView, { type SubVisualProps } from "./SubVisualView";

/** Server pages: the banner photo comes from the build (a replaced photo is swapped in by cms/serve.php). */
export default function SubVisual(props: SubVisualProps) {
  return <SubVisualView banner={heroImages[1]} {...props} />;
}
