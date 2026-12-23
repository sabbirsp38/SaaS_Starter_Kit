"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { useMutation } from "@tanstack/react-query";
import { api, errorMessage } from "@/lib/api/client";
import { FormError, PageHeader } from "@/components/states";
import { Button, buttonVariants } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { cn } from "@/lib/utils";

export function FakeCheckout({ org }: { org: string }) {
  const params = useSearchParams();
  const router = useRouter();
  const session = params.get("session");
  const [error, setError] = useState<string | null>(null);

  const complete = useMutation({
    mutationFn: () => api(`/organizations/${org}/billing/checkout/complete`, { method: "POST", body: { session } }),
    onSuccess: () => router.push(`/${org}/settings/billing?checkout=success`),
    onError: (cause) => setError(errorMessage(cause)),
  });

  return (
    <div className="mx-auto max-w-lg">
      <PageHeader title="Checkout" />
      <Card>
        <CardHeader>
          <CardTitle>Confirm subscription</CardTitle>
          <CardDescription>
            This local environment uses a simulated payment provider. Confirming sends signed billing events through the same webhook processing used by Stripe.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          {!session ? <FormError message="The checkout session is missing. Start checkout again from the billing page." /> : null}
          <FormError message={error} />
          <div className="flex flex-col gap-2 sm:flex-row">
            <Button disabled={!session || complete.isPending} onClick={() => complete.mutate()}>
              {complete.isPending ? "Confirming…" : "Confirm subscription"}
            </Button>
            <Link href={`/${org}/settings/billing?checkout=cancelled`} className={cn(buttonVariants({ variant: "outline" }))}>
              Cancel
            </Link>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}
