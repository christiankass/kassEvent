import type { NextRequest } from "next/server";
import { shortLink } from "@/lib/short-link";

/** Lien court d'un SMS de campagne : la page de l'événement, par l'API (clic compté). */
export function GET(request: NextRequest, { params }: { params: Promise<{ code: string }> }) {
  return shortLink(request, params, "");
}
