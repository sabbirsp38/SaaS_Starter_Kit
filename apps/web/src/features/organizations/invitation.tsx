"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { toast } from "sonner";
import { api, ApiError, errorMessage } from "@/lib/api/client";
import type { Invitation } from "@/lib/api/types";
import { meKey, useMe } from "@/lib/hooks";
import { Button, buttonVariants } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { ErrorState, FormError, LoadingState } from "@/components/states";
import { cn, formatDate } from "@/lib/utils";

export function InvitationPage({ token }: { token: string }) {
  const router = useRouter();
  const queryClient = useQueryClient();
  const me = useMe();
  const [error, setError] = useState<string | null>(null);
  const invitation = useQuery({
    queryKey: ["invitation", token],
    queryFn: async () => (await api<Invitation>(`/invitations/${encodeURIComponent(token)}`)).data,
    retry: false,
  });

  const accept = useMutation({
    mutationFn: async () =>
      (await api<{ organization: { slug: string; name: string } }>(`/invitations/${encodeURIComponent(token)}/accept`, { method: "POST" })).data,
    onSuccess: async (data) => {
      await queryClient.invalidateQueries({ queryKey: meKey });
      toast.success(`You joined ${data.organization.name}.`);
      router.push(`/${data.organization.slug}/dashboard`);
    },
    onError: (cause) => setError(errorMessage(cause)),
  });

  if (invitation.isPending) return <LoadingState label="Loading invitation…" />;
  if (invitation.isError) {
    return <ErrorState title="Invitation unavailable" error={invitation.error} />;
  }

  const item = invitation.data;
  const next = encodeURIComponent(`/invite/${token}`);
  const signedIn = Boolean(me.data);
  const unauthenticated = me.error instanceof ApiError && me.error.status === 401;
  const pending = item.status === "pending";

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <span className="text-xl">Join {item.organization?.name ?? "an organization"}</span>
        </CardTitle>
        <CardDescription>
          {item.invited_by ? `${item.invited_by} invited ` : "You were invited for "}
          <strong>{item.email}</strong> to join as {item.role}.
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        <p className="text-sm text-muted-foreground">
          Status: {item.status}. Expires {formatDate(item.expires_at)}.
        </p>
        {!pending ? <FormError message={`This invitation is ${item.status}.`} /> : null}
        <FormError message={error} />
        {me.isPending ? <LoadingState /> : null}
        {pending && signedIn ? (
          <>
            {me.data && me.data.user.email.toLowerCase() !== item.email.toLowerCase() ? (
              <p className="text-sm text-muted-foreground">
                You are signed in as {me.data.user.email}. Sign in with {item.email} to accept this invitation.
              </p>
            ) : null}
            <Button className="w-full" onClick={() => accept.mutate()} disabled={accept.isPending}>
              {accept.isPending ? "Accepting…" : "Accept invitation"}
            </Button>
          </>
        ) : null}
        {pending && unauthenticated ? (
          <div className="grid gap-2">
            <Link href={`/login?next=${next}`} className={cn(buttonVariants())}>
              Sign in to accept
            </Link>
            <Link href={`/register?next=${next}`} className={cn(buttonVariants({ variant: "outline" }))}>
              Create an account
            </Link>
          </div>
        ) : null}
      </CardContent>
    </Card>
  );
}
