import type { Metadata } from "next";
import { GeneralSettings } from "@/features/organizations/general-settings";

export const metadata: Metadata = { title: "General settings" };

export default async function Page({ params }: { params: Promise<{ org: string }> }) {
  const { org } = await params;
  return <GeneralSettings org={decodeURIComponent(org)} />;
}
