import type { Metadata } from "next";

export const metadata: Metadata = {
  title: "Terms of Service",
  description: "Terms that apply when you use this service.",
  alternates: { canonical: "/terms" },
};

const sections = [
  ["Using the service", "You must provide accurate account information and keep your credentials secure. You are responsible for activity that happens under your account and in organizations you own."],
  ["Organizations and content", "Organization owners control membership and billing for their organization. You keep ownership of the content you add, and you give us permission to store and process it so we can provide the service."],
  ["Subscriptions and billing", "Paid plans renew automatically for the selected monthly or yearly period until cancelled. Cancellation takes effect at the end of the current billing period. Downgrades take effect at the end of the current billing period."],
  ["Acceptable use", "Do not misuse the service, attempt to access data belonging to other organizations, interfere with its operation, or use it for unlawful activity."],
  ["Suspension", "We may suspend accounts or organizations that violate these terms or create a security risk."],
  ["Changes", "We may update these terms. Continued use of the service after an update means you accept the updated terms."],
];

export default function TermsPage() {
  return (
    <article className="mx-auto max-w-3xl px-4 py-16 sm:px-6">
      <h1 className="text-4xl font-bold tracking-tight">Terms of Service</h1>
      <p className="mt-3 text-sm text-muted-foreground">Last updated: December 2026</p>
      <p className="mt-6 text-muted-foreground">
        These terms describe the rules for using this application. Replace this text with terms reviewed for your own product before launch.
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
