"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { api } from "@/lib/api/client";
import { Button, buttonVariants } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError, FormError } from "@/components/states";
import { cn } from "@/lib/utils";
import { applyServerErrors } from "./auth-helpers";

const forgotSchema = z.object({ email: z.email("Enter a valid email address.") });

export function ForgotPasswordForm() {
  const [formError, setFormError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const form = useForm<z.infer<typeof forgotSchema>>({ resolver: zodResolver(forgotSchema), defaultValues: { email: "" } });

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null);
    try {
      const result = await api<{ message: string }>("/auth/forgot-password", { method: "POST", body: values });
      setMessage(result.data.message);
    } catch (error) {
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <span className="text-xl">Forgot your password?</span>
        </CardTitle>
        <CardDescription>Enter your email and we will send you a link to reset it.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        {message ? (
          <p role="status" className="rounded-md border border-border bg-muted px-3 py-2 text-sm">
            {message}
          </p>
        ) : (
          <form onSubmit={onSubmit} className="space-y-4" noValidate>
            <FormError message={formError} />
            <div className="space-y-2">
              <Label htmlFor="email">Email</Label>
              <Input id="email" type="email" autoComplete="email" aria-invalid={Boolean(form.formState.errors.email)} {...form.register("email")} />
              <FieldError id="email-error" message={form.formState.errors.email?.message} />
            </div>
            <Button type="submit" className="w-full" disabled={form.formState.isSubmitting}>
              {form.formState.isSubmitting ? "Sending…" : "Send reset link"}
            </Button>
          </form>
        )}
        <p className="text-center text-sm">
          <Link href="/login" className="text-primary hover:underline">
            Back to sign in
          </Link>
        </p>
      </CardContent>
    </Card>
  );
}

const resetSchema = z
  .object({
    password: z.string().min(10, "Password must be at least 10 characters."),
    password_confirmation: z.string(),
  })
  .refine((values) => values.password === values.password_confirmation, {
    path: ["password_confirmation"],
    message: "Passwords do not match.",
  });

export function ResetPasswordForm() {
  const params = useSearchParams();
  const [formError, setFormError] = useState<string | null>(null);
  const [done, setDone] = useState<string | null>(null);
  const form = useForm<z.infer<typeof resetSchema>>({
    resolver: zodResolver(resetSchema),
    defaultValues: { password: "", password_confirmation: "" },
  });

  const token = params.get("token");
  const email = params.get("email");
  const expires = params.get("expires");
  const signature = params.get("signature");
  const linkComplete = Boolean(token && email && expires && signature);

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null);
    try {
      const result = await api<{ message: string }>("/auth/reset-password", {
        method: "POST",
        body: { ...values, token, email, expires, signature },
      });
      setDone(result.data.message);
    } catch (error) {
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <span className="text-xl">Reset your password</span>
        </CardTitle>
        <CardDescription>{email ? `Choose a new password for ${email}.` : "Choose a new password."}</CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        {done ? (
          <>
            <p role="status" className="rounded-md border border-border bg-muted px-3 py-2 text-sm">
              {done}
            </p>
            <Link href="/login" className={cn(buttonVariants(), "w-full")}>
              Sign in
            </Link>
          </>
        ) : !linkComplete ? (
          <>
            <FormError message="This password reset link is incomplete or invalid. Request a new link." />
            <Link href="/forgot-password" className={cn(buttonVariants({ variant: "outline" }), "w-full")}>
              Request a new link
            </Link>
          </>
        ) : (
          <form onSubmit={onSubmit} className="space-y-4" noValidate>
            <FormError message={formError} />
            <div className="space-y-2">
              <Label htmlFor="password">New password</Label>
              <Input id="password" type="password" autoComplete="new-password" aria-describedby="password-hint" aria-invalid={Boolean(form.formState.errors.password)} {...form.register("password")} />
              <p id="password-hint" className="text-xs text-muted-foreground">
                At least 10 characters.
              </p>
              <FieldError id="password-error" message={form.formState.errors.password?.message} />
            </div>
            <div className="space-y-2">
              <Label htmlFor="password_confirmation">Confirm new password</Label>
              <Input id="password_confirmation" type="password" autoComplete="new-password" aria-invalid={Boolean(form.formState.errors.password_confirmation)} {...form.register("password_confirmation")} />
              <FieldError id="confirmation-error" message={form.formState.errors.password_confirmation?.message} />
            </div>
            <Button type="submit" className="w-full" disabled={form.formState.isSubmitting}>
              {form.formState.isSubmitting ? "Saving…" : "Reset password"}
            </Button>
          </form>
        )}
      </CardContent>
    </Card>
  );
}
