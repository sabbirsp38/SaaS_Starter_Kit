"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState } from "react";
import { useForm, useWatch } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { useRouter } from "next/navigation";
import { api } from "@/lib/api/client";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Checkbox } from "@/components/ui/switch";
import { FieldError, FormError } from "@/components/states";
import { applyServerErrors, oauthErrorMessage, SocialButtons, useAfterLogin } from "./auth-helpers";

const schema = z.object({
  email: z.email("Enter a valid email address."),
  password: z.string().min(1, "Enter your password."),
  remember: z.boolean(),
});

type Values = z.infer<typeof schema>;

export function LoginForm() {
  const params = useSearchParams();
  const router = useRouter();
  const afterLogin = useAfterLogin();
  const [formError, setFormError] = useState<string | null>(oauthErrorMessage(params.get("error")));
  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { email: "", password: "", remember: false },
  });

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null);
    try {
      const result = await api<{ two_factor_required: boolean }>("/auth/login", { method: "POST", body: values });
      if (result.data.two_factor_required) {
        const next = params.get("next");
        router.push(next ? `/login/two-factor?next=${encodeURIComponent(next)}` : "/login/two-factor");
        return;
      }
      await afterLogin(params.get("next"));
    } catch (error) {
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  const errors = form.formState.errors;
  const remember = useWatch({ control: form.control, name: "remember" });

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <span className="text-xl">Sign in</span>
        </CardTitle>
        <CardDescription>Welcome back. Enter your details to continue.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-5">
        <form onSubmit={onSubmit} className="space-y-4" noValidate>
          <FormError message={formError} />
          <div className="space-y-2">
            <Label htmlFor="email">Email</Label>
            <Input id="email" type="email" autoComplete="email" aria-invalid={Boolean(errors.email)} aria-describedby={errors.email ? "email-error" : undefined} {...form.register("email")} />
            <FieldError id="email-error" message={errors.email?.message} />
          </div>
          <div className="space-y-2">
            <div className="flex items-center justify-between">
              <Label htmlFor="password">Password</Label>
              <Link href="/forgot-password" className="text-sm text-primary hover:underline">
                Forgot password?
              </Link>
            </div>
            <Input id="password" type="password" autoComplete="current-password" aria-invalid={Boolean(errors.password)} aria-describedby={errors.password ? "password-error" : undefined} {...form.register("password")} />
            <FieldError id="password-error" message={errors.password?.message} />
          </div>
          <div className="flex items-center gap-2">
            <Checkbox id="remember" checked={remember} onCheckedChange={(checked) => form.setValue("remember", checked === true)} />
            <Label htmlFor="remember" className="font-normal">
              Remember me
            </Label>
          </div>
          <Button type="submit" className="w-full" disabled={form.formState.isSubmitting}>
            {form.formState.isSubmitting ? "Signing in…" : "Sign in"}
          </Button>
        </form>

        <div className="flex items-center gap-3 text-xs text-muted-foreground">
          <span className="h-px flex-1 bg-border" />
          or
          <span className="h-px flex-1 bg-border" />
        </div>
        <SocialButtons />

        <p className="text-center text-sm text-muted-foreground">
          New here?{" "}
          <Link href="/register" className="font-medium text-primary hover:underline">
            Create an account
          </Link>
        </p>
      </CardContent>
    </Card>
  );
}
