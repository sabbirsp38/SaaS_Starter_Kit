import type { Metadata } from "next";
import { Suspense } from "react";
import { BillingPage } from "@/features/billing/billing";
import { LoadingState } from "@/components/states";

export const metadata: Metadata = { title: "Billing" };

export default async function Page({ params }: { params: Promise<{ org: string }> }) {
  const { org } = await params;
  return (
    <Suspense fallback={<LoadingState />}>
      <BillingPage org={decodeURIComponent(org)} />
    </Suspense>
  );
}
