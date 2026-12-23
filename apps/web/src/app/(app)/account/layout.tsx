import { AppShell } from "@/components/app/app-shell";

export default function AccountLayout({ children }: { children: React.ReactNode }) {
  return <AppShell section="account">{children}</AppShell>;
}
