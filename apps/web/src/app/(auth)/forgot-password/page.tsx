import type { Metadata } from "next";
import { ForgotPasswordForm } from "@/features/auth/password-forms";

export const metadata: Metadata = {
  title: "Forgot password",
  description: "Request a link to reset your password.",
};

export default function ForgotPasswordPage() {
  return <ForgotPasswordForm />;
}
