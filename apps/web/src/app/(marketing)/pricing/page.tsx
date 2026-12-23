import type { Metadata } from "next";
import { PlanCards } from "@/features/billing/plan-cards";

export const metadata: Metadata = {
  title: "Pricing",
  description: "Simple monthly and yearly plans for individuals, growing teams and organizations.",
  alternates: { canonical: "/pricing" },
};

export default function PricingPage() {
  return (
    <section className="mx-auto max-w-6xl px-4 py-16 sm:px-6">
      <div className="mb-10 text-center">
        <h1 className="text-4xl font-bold tracking-tight">Pricing</h1>
        <p className="mt-3 text-muted-foreground">Choose a plan that fits your team. Change or cancel at any time.</p>
      </div>
      <PlanCards />
    </section>
  );
}
