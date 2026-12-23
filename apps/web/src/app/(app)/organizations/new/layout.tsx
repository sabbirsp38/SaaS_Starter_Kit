import { AppShell } from "@/components/app/app-shell";

export default function NewOrganizationLayout({ children }: { children: React.ReactNode }) {
  return <AppShell section="account">{children}</AppShell>;
}
