import type { Metadata } from "next";
import { Suspense } from "react";
import { LinkAccountForm } from "@/features/auth/link-account-form";
import { LoadingState } from "@/components/states";

export const metadata: Metadata = { title: "Link your account" };

export default function LinkAccountPage() {
  return (
    <Suspense fallback={<LoadingState />}>
      <LinkAccountForm />
    </Suspense>
  );
}
