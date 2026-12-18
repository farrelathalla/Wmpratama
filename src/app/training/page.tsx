import type { Metadata } from "next";
import IndexPage from "@/components/sub/IndexPage";
import { TRAINING_NOTE, training } from "@/lib/content";

export const metadata: Metadata = { title: "Safety Training", description: "In-house Confined Space, Authorized Gas Tester and H2S Safety Awareness training from WMP." };

export default function TrainingPage() {
  return (
    <IndexPage
      section="Training"
      href="/training"
      title="Safety Training"
      intro="Building people competence for high-risk work"
      note={TRAINING_NOTE}
      pages={training}
      siblings={training.map((t) => ({ label: t.name, href: `/training/${t.slug}` }))}
    />
  );
}
