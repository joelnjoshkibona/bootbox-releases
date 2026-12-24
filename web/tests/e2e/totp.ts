import { createHmac } from 'node:crypto'

/** The shared authenticator key of the demo accounts (UsersFactory::TWO_FACTOR_SECRET): local and test data only. */
export const DEMO_TOTP_SECRET = 'JBSWY3DPEHPK3PXP'

const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'

function base32(secret: string): Buffer {
  let bits = ''
  for (const ch of secret.replace(/=+$/, '').toUpperCase()) bits += ALPHABET.indexOf(ch).toString(2).padStart(5, '0')
  const bytes: number[] = []
  for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2))
  return Buffer.from(bytes)
}

/** RFC 6238: the 6-digit code of an authenticator app (SHA-1, 30 second steps) at `at` (default now). */
export function totp(secret: string = DEMO_TOTP_SECRET, at: number = Date.now()): string {
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(at / 1000 / 30)))
  const hmac = createHmac('sha1', base32(secret)).update(counter).digest()
  const offset = hmac[hmac.length - 1] & 0x0f
  const code = (hmac.readUInt32BE(offset) & 0x7fffffff) % 1_000_000
  return String(code).padStart(6, '0')
}
