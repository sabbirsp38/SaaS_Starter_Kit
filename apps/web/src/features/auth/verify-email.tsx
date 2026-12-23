"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { api, errorMessage } from "@/lib/api/client";
import { buttonVariants } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { LoadingState } from "@/components/states";
import { cn } from "@/lib/utils";

export function VerifyEmail({ id, hash }: { id: string; hash: string }) {
  const params = useSearchParams();
  const [state, setState] = useState<{ status: "loading" | "success" | "error"; message?: string }>({ status: "loading" });
  const started = useRef(false);

  useEffect(() => {
    if (started.current) return;
    started.current = true;
    api(`/auth/email/verify/${encodeURIComponent(id)}/${encodeURIComponent(hash)}`, {
      query: {
        token: params.get("token"),
        expires: params.get("expires"),
        signature: params.get("signature"),
      },
    })
      .then(() => setState({ status: "success" }))
      .catch((error: unknown) => setState({ status: "error", message: errorMessage(error) }));
  }, [id, hash, params]);

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <span className="text-xl">Email verification</span>
        </CardTitle>
        <CardDescription>
          {state.status === "success" ? "Your email address has been verified." : state.status === "error" ? "We could not verify this link." : "Checking your verification link."}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        {state.status === "loading" ? <LoadingState label="Verifying…" /> : null}
        {state.status === "error" ? (
          <p role="alert" className="text-sm text-destructive">
            {state.message}
          </p>
        ) : null}
        {state.status !== "loading" ? (
          <Link href={state.status === "success" ? "/account/profile" : "/login"} className={cn(buttonVariants(), "w-full")}>
            {state.status === "success" ? "Continue to your account" : "Go to sign in"}
          </Link>
        ) : null}
      </CardContent>
    </Card>
  );
}
