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
import { titleCase } from "@/lib/utils";
import { applyServerErrors, useAfterLogin } from "./auth-helpers";

const schema = z.object({
  password: z.string().min(1, "Enter your password."),
  code: z.string().optional(),
});

export function LinkAccountForm() {
  const params = useSearchParams();
  const afterLogin = useAfterLogin();
  const provider = titleCase(params.get("provider") ?? "provider");
  const [formError, setFormError] = useState<string | null>(null);
  const form = useForm<z.infer<typeof schema>>({ resolver: zodResolver(schema), defaultValues: { password: "", code: "" } });

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null);
    try {
      await api("/auth/oauth/link", {
        method: "POST",
        body: { password: values.password, code: values.code || undefined },
      });
      await afterLogin();
    } catch (error) {
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <span className="text-xl">Link {provider} to your account</span>
        </CardTitle>
        <CardDescription>
          An account with this email already exists. Enter its password to confirm that you own it and link {provider}.
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        <form onSubmit={onSubmit} className="space-y-4" noValidate>
          <FormError message={formError} />
          <div className="space-y-2">
            <Label htmlFor="password">Password</Label>
            <Input id="password" type="password" autoComplete="current-password" aria-invalid={Boolean(form.formState.errors.password)} {...form.register("password")} />
            <FieldError id="password-error" message={form.formState.errors.password?.message} />
          </div>
          <div className="space-y-2">
            <Label htmlFor="code">Authentication code (if two-factor is enabled)</Label>
            <Input id="code" inputMode="numeric" autoComplete="one-time-code" aria-invalid={Boolean(form.formState.errors.code)} {...form.register("code")} />
            <FieldError id="code-error" message={form.formState.errors.code?.message} />
          </div>
          <Button type="submit" className="w-full" disabled={form.formState.isSubmitting}>
            {form.formState.isSubmitting ? "Linking…" : "Link account"}
          </Button>
        </form>
        <p className="text-center text-sm">
          <Link href="/login" className="text-primary hover:underline">
            Cancel
          </Link>
        </p>
      </CardContent>
    </Card>
  );
}
