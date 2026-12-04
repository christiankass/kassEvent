import { NextResponse, type NextRequest } from "next/server";
import { API_URL } from "./api";

/**
 * Lien court d'un SMS de campagne ({app}/s/{code}, ou …/stop) : renvoyé vers l'API, qui note le clic
 * puis mène à la page de l'événement (ou à la désinscription). Un code mal formé mène à l'accueil.
 */
export async function shortLink(request: NextRequest, params: Promise<{ code: string }>, suffix: "" | "/stop") {
  const { code } = await params;
  if (!/^[A-Za-z0-9]{8}$/.test(code)) return NextResponse.redirect(new URL("/", request.url));
  return NextResponse.redirect(`${API_URL}/public/links/${code}${suffix}`);
}
