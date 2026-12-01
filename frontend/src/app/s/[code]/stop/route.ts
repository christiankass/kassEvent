import type { NextRequest } from "next/server";
import { shortLink } from "@/lib/short-link";

/** « STOP » d'un SMS ({app}/s/{code}/stop) : la page de désinscription du contact, par l'API. */
export function GET(request: NextRequest, { params }: { params: Promise<{ code: string }> }) {
  return shortLink(request, params, "/stop");
}
