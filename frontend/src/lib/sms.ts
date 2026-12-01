/**
 * Longueur d'un SMS, comme le serveur (SmsSender) : 160 caractères (153 par morceau) en alphabet GSM,
 * 70 (67) dès qu'un caractère en sort. Les accents et guillemets courants sont remplacés avant l'envoi.
 */
const GSM = "@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
const GSM_EXTENDED = "^{}\\[~]|€";
const PLAIN: Record<string, string> = {
  "’": "'", "‘": "'", "“": '"', "”": '"', "–": "-", "—": "-", "…": "...", " ": " ", " ": " ",
  â: "a", ê: "e", ë: "e", î: "i", ï: "i", ô: "o", û: "u", ü: "u", ÿ: "y", ç: "c",
  À: "A", Â: "A", È: "E", Ê: "E", Ë: "E", Î: "I", Ï: "I", Ô: "O", Û: "U", Ù: "U", œ: "oe", Œ: "OE",
};

export function normalizeSms(text: string): string {
  return [...text.replace(/«\s*/gu, '"').replace(/\s*»/gu, '"')].map((char) => PLAIN[char] ?? char).join("");
}

export function smsSegments(text: string): number {
  let length = 0;
  for (const char of text) {
    if (GSM_EXTENDED.includes(char)) length += 2;
    else if (GSM.includes(char)) length += 1;
    else return split(text.length, 70, 67); // UCS-2 : unités UTF-16, comme text.length
  }
  return split(length, 160, 153);
}

const split = (length: number, single: number, part: number) => (length <= single ? 1 : Math.ceil(length / part));
