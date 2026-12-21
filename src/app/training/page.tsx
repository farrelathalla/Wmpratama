import type { Metadata } from "next";
import Live from "@/components/live/Live";
import PageIndexLive from "@/components/live/PageIndexLive";
import { TRAINING_NOTE } from "@/lib/content";

export const metadata: Metadata = { title: "Safety Training", description: "In-house Confined Space, Authorized Gas Tester and H2S Safety Awareness training from WMP." };

export default function TrainingPage() {
  return (
    <Live region="index-training">
      <PageIndexLive kind="training" section="Training" title="Safety Training" intro="Building people competence for high-risk work" note={TRAINING_NOTE} />
    </Live>
  );
}
