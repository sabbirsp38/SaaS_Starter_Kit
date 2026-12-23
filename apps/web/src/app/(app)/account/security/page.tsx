import type { Metadata } from "next";
import { Suspense } from "react";
import { SecurityPage } from "@/features/account/security";
import { LoadingState } from "@/components/states";

export const metadata: Metadata = { title: "Security" };

export default function Page() {
  return (
    <Suspense fallback={<LoadingState />}>
      <SecurityPage />
    </Suspense>
  );
}
