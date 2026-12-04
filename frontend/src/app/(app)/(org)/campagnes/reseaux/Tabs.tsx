"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useI18n } from "@/lib/i18n/I18nProvider";
import styles from "./social.module.css";

/** Bascule entre les messages aux contacts (e-mail, WhatsApp, SMS) et les réseaux sociaux. */
export function CampaignTabs() {
  const { t } = useI18n();
  const social = usePathname().startsWith("/campagnes/reseaux");
  return (
    <nav className={styles.tabs} aria-label={t.campaigns.title}>
      <Link href="/campagnes" aria-current={social ? undefined : "page"}>
        {t.social.messages}
      </Link>
      <Link href="/campagnes/reseaux" aria-current={social ? "page" : undefined}>
        {t.social.tab}
      </Link>
    </nav>
  );
}
