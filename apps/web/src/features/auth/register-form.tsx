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
import { applyServerErrors, SocialButtons, useAfterLogin } from "./auth-helpers";

const schema = z
  .object({
    name: z.string().trim().min(1, "Enter your name.").max(255),
    email: z.email("Enter a valid email address."),
    organization_name: z.string().trim().max(255).optional(),
    password: z.string().min(10, "Password must be at least 10 characters."),
    password_confirmation: z.string(),
  })
  .refine((values) => values.password === values.password_confirmation, {
    path: ["password_confirmation"],
    message: "Passwords do not match.",
  });

type Values = z.infer<typeof schema>;

export function RegisterForm() {
  const params = useSearchParams();
  const afterLogin = useAfterLogin();
  const [formError, setFormError] = useState<string | null>(null);
  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { name: "", email: "", organization_name: "", password: "", password_confirmation: "" },
  });
  const errors = form.formState.errors;

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null);
    try {
      await api("/auth/register", {
        method: "POST",
        body: { ...values, organization_name: values.organization_name || undefined },
      });
      const next = params.get("next");
      await afterLogin(next);
    } catch (error) {
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <span className="text-xl">Create your account</span>
        </CardTitle>
        <CardDescription>Start with your own organization. You can invite teammates later.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-5">
        <form onSubmit={onSubmit} className="space-y-4" noValidate>
          <FormError message={formError} />
          <div className="space-y-2">
            <Label htmlFor="name">Name</Label>
            <Input id="name" autoComplete="name" aria-invalid={Boolean(errors.name)} aria-describedby={errors.name ? "name-error" : undefined} {...form.register("name")} />
            <FieldError id="name-error" message={errors.name?.message} />
          </div>
          <div className="space-y-2">
            <Label htmlFor="email">Email</Label>
            <Input id="email" type="email" autoComplete="email" aria-invalid={Boolean(errors.email)} aria-describedby={errors.email ? "email-error" : undefined} {...form.register("email")} />
            <FieldError id="email-error" message={errors.email?.message} />
          </div>
          <div className="space-y-2">
            <Label htmlFor="organization_name">Organization name (optional)</Label>
            <Input id="organization_name" autoComplete="organization" {...form.register("organization_name")} />
            <FieldError id="organization-error" message={errors.organization_name?.message} />
          </div>
          <div className="space-y-2">
            <Label htmlFor="password">Password</Label>
            <Input id="password" type="password" autoComplete="new-password" aria-invalid={Boolean(errors.password)} aria-describedby="password-hint password-error" {...form.register("password")} />
            <p id="password-hint" className="text-xs text-muted-foreground">
              At least 10 characters.
            </p>
            <FieldError id="password-error" message={errors.password?.message} />
          </div>
          <div className="space-y-2">
            <Label htmlFor="password_confirmation">Confirm password</Label>
            <Input id="password_confirmation" type="password" autoComplete="new-password" aria-invalid={Boolean(errors.password_confirmation)} aria-describedby={errors.password_confirmation ? "confirmation-error" : undefined} {...form.register("password_confirmation")} />
            <FieldError id="confirmation-error" message={errors.password_confirmation?.message} />
          </div>
          <p className="text-xs text-muted-foreground">
            By creating an account you agree to the{" "}
            <Link href="/terms" className="text-primary hover:underline">
              Terms
            </Link>{" "}
            and{" "}
            <Link href="/privacy" className="text-primary hover:underline">
              Privacy Policy
            </Link>
            .
          </p>
          <Button type="submit" className="w-full" disabled={form.formState.isSubmitting}>
            {form.formState.isSubmitting ? "Creating account…" : "Create account"}
          </Button>
        </form>
        <div className="flex items-center gap-3 text-xs text-muted-foreground">
          <span className="h-px flex-1 bg-border" />
          or
          <span className="h-px flex-1 bg-border" />
        </div>
        <SocialButtons />
        <p className="text-center text-sm text-muted-foreground">
          Already have an account?{" "}
          <Link href="/login" className="font-medium text-primary hover:underline">
            Sign in
          </Link>
        </p>
      </CardContent>
    </Card>
  );
}
