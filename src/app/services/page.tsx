import type { Metadata } from "next";
import Live from "@/components/live/Live";
import PageIndexLive from "@/components/live/PageIndexLive";

export const metadata: Metadata = { title: "Services", description: "Spool pipe fabrication, chemical cleaning and pressurized welding chamber services from WMP." };

export default function ServicesPage() {
  return (
    <Live region="index-services">
      <PageIndexLive kind="services" section="Services" title="Our Services" intro="We are here for Our Clients" />
    </Live>
  );
}
