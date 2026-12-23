import type { Metadata } from "next";
import { Suspense } from "react";
import { RegisterForm } from "@/features/auth/register-form";
import { LoadingState } from "@/components/states";

export const metadata: Metadata = {
  title: "Create an account",
  description: "Create your SaaS Starter Kit account and organization.",
};

export default function RegisterPage() {
  return (
    <Suspense fallback={<LoadingState />}>
      <RegisterForm />
    </Suspense>
  );
}
