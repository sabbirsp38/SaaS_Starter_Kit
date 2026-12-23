import type { Metadata } from "next";
import { Suspense } from "react";
import { TwoFactorChallengeForm } from "@/features/auth/two-factor-challenge";
import { LoadingState } from "@/components/states";

export const metadata: Metadata = { title: "Two-factor authentication" };

export default function TwoFactorPage() {
  return (
    <Suspense fallback={<LoadingState />}>
      <TwoFactorChallengeForm />
    </Suspense>
  );
}
