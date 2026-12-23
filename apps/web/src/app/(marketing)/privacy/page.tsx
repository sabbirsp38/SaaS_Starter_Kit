import type { Metadata } from "next";

export const metadata: Metadata = {
  title: "Privacy Policy",
  description: "How this service collects, uses and protects personal information.",
  alternates: { canonical: "/privacy" },
};

const sections = [
  ["Information we collect", "We collect the account details you provide, such as your name and email address, organization membership, and records needed for billing. We also record security events, including sign-ins and the IP address associated with them."],
  ["How we use information", "We use this information to provide the service, authenticate you, send account and notification emails, process subscriptions, and protect accounts from misuse."],
  ["Service providers", "Payments are processed by our payment provider. We do not store full card numbers. Email delivery and file storage may be handled by infrastructure providers."],
  ["Cookies", "We use a session cookie to keep you signed in and a security cookie to protect forms from cross-site request forgery. Your theme preference is stored in your browser."],
  ["Retention and your choices", "You can update your profile and notification preferences from your account settings. Contact us to request access to or deletion of your personal information."],
  ["Security", "Passwords, recovery codes and API keys are stored using one-way hashes. Connections should use HTTPS in production."],
];

export default function PrivacyPage() {
  return (
    <article className="mx-auto max-w-3xl px-4 py-16 sm:px-6">
      <h1 className="text-4xl font-bold tracking-tight">Privacy Policy</h1>
      <p className="mt-3 text-sm text-muted-foreground">Last updated: December 2026</p>
      <p className="mt-6 text-muted-foreground">
        This policy explains how personal information is handled. Replace this text with a policy reviewed for your own product before launch.
      </p>
      <div className="mt-8 space-y-8">
        {sections.map(([title, body]) => (
          <section key={title}>
            <h2 className="text-xl font-semibold">{title}</h2>
            <p className="mt-2 leading-7 text-muted-foreground">{body}</p>
          </section>
        ))}
      </div>
    </article>
  );
}
