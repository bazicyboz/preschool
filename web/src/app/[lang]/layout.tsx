import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { AppProviders } from "@/components/AppProviders";
import { dir, isLocale, locales } from "@/lib/i18n";
import "../globals.css";

export const metadata: Metadata = {
  title: "Preschool CRM",
  description: "Admissions CRM and preschool management",
};

export function generateStaticParams() {
  return locales.map((lang) => ({ lang }));
}

export default async function RootLayout({ children, params }: LayoutProps<"/[lang]">) {
  const { lang } = await params;
  if (!isLocale(lang)) notFound();

  return (
    <html lang={lang} dir={dir(lang)} className="h-full antialiased">
      <body className="min-h-full">
        <AppProviders locale={lang}>{children}</AppProviders>
      </body>
    </html>
  );
}
