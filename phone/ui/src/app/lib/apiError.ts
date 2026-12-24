export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
    public errors: Record<string, string[]> = {},
    public data: unknown = null,
    /** The request's id, shown as Reference when the server failed (5xx): its log holds the same one. */
    public reference = '',
  ) {
    super(message)
  }
}
