import type { Metadata } from "next";
import { Suspense } from "react";
import { FakeCheckout } from "@/features/billing/fake-checkout";
import { LoadingState } from "@/components/states";

export const metadata: Metadata = { title: "Checkout" };

export default async function Page({ params }: { params: Promise<{ org: string }> }) {
  const { org } = await params;
  return (
    <Suspense fallback={<LoadingState />}>
      <FakeCheckout org={decodeURIComponent(org)} />
    </Suspense>
  );
}
