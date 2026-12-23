"use client";

import { useQueryClient } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import type { FieldValues, Path, UseFormSetError } from "react-hook-form";
import { api, ApiError, errorMessage, fieldErrors } from "@/lib/api/client";
import type { Me } from "@/lib/api/types";
import { meKey } from "@/lib/hooks";

export function safeNext(value: string | null | undefined): string | null {
  if (!value || !value.startsWith("/") || value.startsWith("//")) return null;
  return value;
}

export function applyServerErrors<T extends FieldValues>(
  error: unknown,
  setError: UseFormSetError<T>,
  setFormError: (message: string | null) => void,
) {
  const fields = fieldErrors(error);
  const entries = Object.entries(fields);
  for (const [name, messages] of entries) {
    setError(name as Path<T>, { type: "server", message: messages[0] });
  }
  if (entries.length === 0 || !(error instanceof ApiError) || error.status !== 422) {
    setFormError(errorMessage(error));
  } else {
    setFormError(null);
  }
}

export function useAfterLogin() {
  const router = useRouter();
  const queryClient = useQueryClient();

  return async (next?: string | null) => {
    queryClient.clear();
    const target = safeNext(next);
    if (target) {
      router.push(target);
      return;
    }
    try {
      const me = (await api<Me>("/me")).data;
      queryClient.setQueryData(meKey, me);
      const organization = me.organizations[0];
      router.push(organization ? `/${organization.slug}/dashboard` : "/organizations/new");
    } catch {
      router.push("/organizations/new");
    }
  };
}

export function SocialButtons({ intent }: { intent?: "link" }) {
  const suffix = intent === "link" ? "?intent=link" : "";
  return (
    <div className="grid gap-2">
      <a
        href={`/api/v1/auth/google/redirect${suffix}`}
        className="inline-flex h-10 items-center justify-center rounded-md border border-border bg-card px-4 text-sm font-medium hover:bg-muted"
      >
        Continue with Google
      </a>
      <a
        href={`/api/v1/auth/github/redirect${suffix}`}
        className="inline-flex h-10 items-center justify-center rounded-md border border-border bg-card px-4 text-sm font-medium hover:bg-muted"
      >
        Continue with GitHub
      </a>
    </div>
  );
}

const oauthErrors: Record<string, string> = {
  google_not_configured: "Google sign-in is not configured on this server.",
  github_not_configured: "GitHub sign-in is not configured on this server.",
  oauth_failed: "Sign-in with the provider failed. Please try again.",
  oauth_email_missing: "The provider did not share an email address.",
  oauth_email_unverified: "The provider has not verified this email address, so it cannot be used to sign in.",
  account_suspended: "This account has been suspended.",
  oauth_already_linked: "That provider account is already linked to another user.",
};

export function oauthErrorMessage(code: string | null): string | null {
  if (!code) return null;
  return oauthErrors[code] ?? "Sign-in failed. Please try again.";
}
