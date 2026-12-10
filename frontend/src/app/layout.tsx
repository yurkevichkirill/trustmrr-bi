import type { Metadata, Viewport } from "next";
import type { ReactNode } from "react";
import { AppProviders } from "@/components/AppProviders";
import "./globals.css";

export const metadata: Metadata = {
  title: "TrustMRR BI — анализ рынка интернет-стартапов",
  description: "BI-система анализа рынка интернет-стартапов с верифицированной выручкой (данные TrustMRR)",
};

export const viewport: Viewport = { themeColor: "#2a78d6" };

export default function RootLayout({ children }: Readonly<{ children: ReactNode }>) {
  return (
    <html lang="ru">
      <body>
        <AppProviders>{children}</AppProviders>
      </body>
    </html>
  );
}
