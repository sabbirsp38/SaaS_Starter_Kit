import { AppShell } from "@/components/app/app-shell";

export default async function OrganizationLayout({
  children,
  params,
}: {
  children: React.ReactNode;
  params: Promise<{ org: string }>;
}) {
  const { org } = await params;
  return (
    <AppShell section="organization" org={decodeURIComponent(org)}>
      {children}
    </AppShell>
  );
}
