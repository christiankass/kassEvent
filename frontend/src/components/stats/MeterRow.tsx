import type { ReactNode } from "react";
import styles from "./stats.module.css";

/** Ligne avec un nom, un montant, une jauge (0 à 1) et un détail. */
export function MeterRow({ name, amount, ratio, meta }: { name: ReactNode; amount: string; ratio: number; meta: string }) {
  return (
    <li>
      <div className={styles.rowHead}>
        <span className={styles.rowName}>{name}</span>
        <span className={styles.figures}>{amount}</span>
      </div>
      <span className={styles.meter} aria-hidden>
        <span style={{ width: `${Math.min(1, Math.max(0, ratio)) * 100}%` }} />
      </span>
      <span className={styles.rowMeta}>{meta}</span>
    </li>
  );
}
