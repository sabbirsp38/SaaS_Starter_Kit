import type { Metadata } from "next";
import { NewOrganization } from "@/features/organizations/new-organization";

export const metadata: Metadata = { title: "Create organization" };

export default function Page() {
  return <NewOrganization />;
}
