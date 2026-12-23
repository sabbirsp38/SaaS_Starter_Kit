import type { Metadata } from "next";
import Link from "next/link";
import { Building2, CreditCard, KeyRound, LockKeyhole, ShieldCheck, Users } from "lucide-react";
import { buttonVariants } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { cn } from "@/lib/utils";

export const metadata: Metadata = {
  title: "SaaS Starter Kit — Launch your multi-tenant product",
  description:
    "Authentication, organizations, roles, subscriptions and an admin panel, ready for your next SaaS product.",
  alternates: { canonical: "/" },
};

const features = [
  {
    icon: LockKeyhole,
    title: "Secure authentication",
    description: "Email and password, email verification, password reset, Google and GitHub sign-in, and two-factor authentication.",
  },
  {
    icon: Building2,
    title: "Multi-tenant organizations",
    description: "Organizations with owners, admins and members. Every tenant query is scoped so organizations stay isolated.",
  },
  {
    icon: Users,
    title: "Team invitations",
    description: "Invite teammates by email, choose their role, and resend or revoke invitations before they expire.",
  },
  {
    icon: CreditCard,
    title: "Subscriptions",
    description: "Monthly and yearly plans, checkout, upgrades, scheduled downgrades, invoices and a customer portal.",
  },
  {
    icon: KeyRound,
    title: "API keys",
    description: "Scoped organization API keys that are shown once, stored hashed and can be revoked at any time.",
  },
  {
    icon: ShieldCheck,
    title: "Admin and audit log",
    description: "A platform panel to manage users and organizations, with an audit trail for sensitive actions.",
  },
];

export default function HomePage() {
  return (
    <>
      <section className="mx-auto max-w-6xl px-4 py-20 text-center sm:px-6 sm:py-28">
        <p className="mb-4 inline-flex rounded-full border border-border bg-card px-3 py-1 text-sm text-muted-foreground">
          Next.js and Laravel, ready for multi-tenant SaaS
        </p>
        <h1 className="mx-auto max-w-3xl text-4xl font-bold tracking-tight sm:text-6xl">
          The foundation for your next SaaS product
        </h1>
        <p className="mx-auto mt-6 max-w-2xl text-lg text-muted-foreground">
          Start with authentication, organizations, billing and administration already built, and spend your time on the features your customers need.
        </p>
        <div className="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
          <Link href="/register" className={cn(buttonVariants({ size: "lg" }))}>
            Create your account
          </Link>
          <Link href="/pricing" className={cn(buttonVariants({ size: "lg", variant: "outline" }))}>
            View pricing
          </Link>
        </div>
      </section>

      <section aria-labelledby="features-heading" className="border-y border-border bg-card">
        <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6">
          <h2 id="features-heading" className="text-center text-3xl font-semibold tracking-tight">
            Everything a SaaS product needs on day one
          </h2>
          <div className="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            {features.map((feature) => (
              <Card key={feature.title}>
                <CardHeader>
                  <feature.icon className="mb-2 h-6 w-6 text-primary" aria-hidden="true" />
                  <CardTitle>{feature.title}</CardTitle>
                  <CardDescription>{feature.description}</CardDescription>
                </CardHeader>
                <CardContent />
              </Card>
            ))}
          </div>
        </div>
      </section>

      <section className="mx-auto max-w-4xl px-4 py-20 text-center sm:px-6">
        <h2 className="text-3xl font-semibold tracking-tight">Ready to build?</h2>
        <p className="mt-3 text-muted-foreground">Create an organization and invite your team in a few minutes.</p>
        <Link href="/register" className={cn(buttonVariants({ size: "lg" }), "mt-6")}>
          Get started for free
        </Link>
      </section>
    </>
  );
}
