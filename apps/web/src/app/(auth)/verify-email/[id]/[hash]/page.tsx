import type { Metadata } from "next";
import { Suspense } from "react";
import { VerifyEmail } from "@/features/auth/verify-email";
import { LoadingState } from "@/components/states";

export const metadata: Metadata = { title: "Verify email" };

export default async function VerifyEmailPage({ params }: { params: Promise<{ id: string; hash: string }> }) {
  const { id, hash } = await params;
  return (
    <Suspense fallback={<LoadingState />}>
      <VerifyEmail id={id} hash={hash} />
    </Suspense>
  );
}
