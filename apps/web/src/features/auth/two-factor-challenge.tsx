"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { api } from "@/lib/api/client";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError, FormError } from "@/components/states";
import { applyServerErrors, useAfterLogin } from "./auth-helpers";

const schema = z.object({ value: z.string().trim().min(1, "Enter a code.") });

export function TwoFactorChallengeForm() {
  const params = useSearchParams();
  const afterLogin = useAfterLogin();
  const [recovery, setRecovery] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const form = useForm<z.infer<typeof schema>>({ resolver: zodResolver(schema), defaultValues: { value: "" } });

  const onSubmit = form.handleSubmit(async ({ value }) => {
    setFormError(null);
    try {
      await api("/auth/two-factor-challenge", {
        method: "POST",
        body: recovery ? { recovery_code: value } : { code: value },
      });
      await afterLogin(params.get("next"));
    } catch (error) {
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <span className="text-xl">Two-factor authentication</span>
        </CardTitle>
        <CardDescription>
          {recovery ? "Enter one of your recovery codes." : "Enter the 6-digit code from your authenticator app."}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        <form onSubmit={onSubmit} className="space-y-4" noValidate>
          <FormError message={formError} />
          <div className="space-y-2">
            <Label htmlFor="code">{recovery ? "Recovery code" : "Authentication code"}</Label>
            <Input
              id="code"
              inputMode={recovery ? "text" : "numeric"}
              autoComplete="one-time-code"
              autoFocus
              aria-invalid={Boolean(form.formState.errors.value)}
              {...form.register("value")}
            />
            <FieldError id="code-error" message={form.formState.errors.value?.message} />
          </div>
          <Button type="submit" className="w-full" disabled={form.formState.isSubmitting}>
            {form.formState.isSubmitting ? "Checking…" : "Verify"}
          </Button>
        </form>
        <Button variant="link" className="w-full" onClick={() => setRecovery((value) => !value)}>
          {recovery ? "Use an authenticator code" : "Use a recovery code"}
        </Button>
        <p className="text-center text-sm">
          <Link href="/login" className="text-primary hover:underline">
            Back to sign in
          </Link>
        </p>
      </CardContent>
    </Card>
  );
}
