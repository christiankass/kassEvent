import { FacebookLogo, InstagramLogo, LinkedinLogo, TiktokLogo } from "@phosphor-icons/react";
import type { Network } from "@/lib/social";

const ICONS = { facebook: FacebookLogo, instagram: InstagramLogo, linkedin: LinkedinLogo, tiktok: TiktokLogo };

export function NetworkIcon({ network, size = 22 }: { network: Network; size?: number }) {
  const Icon = ICONS[network];
  return <Icon size={size} weight="fill" aria-hidden />;
}
