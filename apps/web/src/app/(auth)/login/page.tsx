import type { Metadata } from "next";
import { Suspense } from "react";
import { LoginForm } from "@/features/auth/login-form";
import { LoadingState } from "@/components/states";

export const metadata: Metadata = {
  title: "Sign in",
  description: "Sign in to your SaaS Starter Kit account.",
};

export default function LoginPage() {
  return (
    <Suspense fallback={<LoadingState />}>
      <LoginForm />
    </Suspense>
  );
}
