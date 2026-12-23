import type { Metadata } from "next";
import { ApiKeysPage } from "@/features/api-keys/api-keys";

export const metadata: Metadata = { title: "API keys" };

export default async function Page({ params }: { params: Promise<{ org: string }> }) {
  const { org } = await params;
  return <ApiKeysPage org={decodeURIComponent(org)} />;
}
