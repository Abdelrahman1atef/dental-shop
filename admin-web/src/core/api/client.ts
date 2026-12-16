import axios, { type AxiosResponse } from "axios";
import { z } from "zod";
import { localization } from "@/core/localization";

const prefix = "/api/v1";
const csrfPath = "/sanctum/admin/csrf-cookie";
const timeout = 30_000;

const transport = axios.create({
  timeout,
  adapter: "fetch",
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: "__Host-dental-admin-csrf",
  xsrfHeaderName: "X-Admin-CSRF",
  headers: { Accept: "application/json" },
});

transport.interceptors.request.use((config) => {
  config.headers.set("Accept-Language", localization.resolvedLanguage ?? "ar");
  return config;
});

const pagination = z
  .object({
    current_page: z.int().min(1),
    per_page: z.int().min(1).max(100),
    last_page: z.int().min(1),
    total: z.int().nonnegative(),
    has_more: z.boolean(),
  })
  .refine(
    (page) =>
      page.last_page === Math.max(1, Math.ceil(page.total / page.per_page)) &&
      page.has_more === page.current_page < page.last_page,
  );

export const apiFailureSchema = z.object({
  status: z.literal(false),
  message: z.string(),
  code: z.string().regex(/^[A-Z][A-Z0-9_]*$/),
  data: z.null(),
  errors: z.record(z.string(), z.array(z.string())).optional(),
});

export interface ApiResult<T> {
  body: T;
  status: number;
  requestId?: string;
  etag?: string;
  location?: string;
}

export interface ApiBinaryResult {
  body: Blob;
  mimeType: string;
  requestId?: string;
}

export type Pagination = z.infer<typeof pagination>;
export type ApiFailure = z.infer<typeof apiFailureSchema>;
export interface ApiSuccess<T> {
  status: true;
  message: string;
  data: T;
}
export interface PaginatedSuccess<T> extends ApiSuccess<T[]> {
  pagination: Pagination;
}

export function success<T>(data: z.ZodType<T>) {
  return z.object({
    status: z.literal(true),
    message: z.string(),
    data,
  });
}

export function paginated<T>(item: z.ZodType<T>) {
  return success(z.array(item))
    .extend({ pagination })
    .refine(({ data, pagination: page }) =>
      page.current_page > page.last_page
        ? data.length === 0
        : data.length <= page.per_page,
    );
}

type Method = "GET" | "POST" | "PATCH" | "PUT" | "DELETE";
type ErrorKind = "http" | "network" | "timeout" | "cancelled" | "contract";

export class ApiError extends Error {
  constructor(
    readonly kind: ErrorKind,
    readonly method: Method,
    readonly status?: number,
    readonly requestId?: string,
    readonly retryAfterMs?: number,
    readonly code?: string,
    readonly fieldErrors?: ApiFailure["errors"],
  ) {
    super(code ?? kind);
    this.name = "ApiError";
  }
}

/**
 * The server's clock, as far as the client can tell.
 *
 * Every response carries a `Date` header, and a shop whose laptop clock is ten minutes fast would otherwise default a
 * handover moment the server refuses as being in the future. Each response records the offset between the two clocks;
 * `now()` reports the moment the server would call now. With no response seen yet the offset is zero, and the local
 * clock is the best guess there is.
 */
export const serverClock = {
  offsetMs: 0,
  observe(header: unknown) {
    if (typeof header !== "string") return;
    const parsed = Date.parse(header);
    if (Number.isNaN(parsed)) return;
    serverClock.offsetMs = parsed - Date.now();
  },
  now(): Date {
    return new Date(Date.now() + serverClock.offsetMs);
  },
};

function requestId(response: AxiosResponse) {
  const value = response.headers["x-request-id"];
  return typeof value === "string" && z.uuid().safeParse(value).success
    ? value
    : undefined;
}

function retryAfter(response: AxiosResponse) {
  const value = response.headers["retry-after"];
  if (typeof value !== "string") return undefined;
  const delay = /^\d+$/.test(value)
    ? Number(value) * 1000
    : Date.parse(value) - Date.now();
  return Number.isNaN(delay) ? undefined : Math.max(0, delay);
}

function normalize(error: unknown, method: Method): ApiError {
  if (!axios.isAxiosError(error)) return new ApiError("contract", method);
  if (axios.isCancel(error)) return new ApiError("cancelled", method);
  if (error.code === "ECONNABORTED" || error.code === "ETIMEDOUT") {
    return new ApiError("timeout", method);
  }

  const response = error.response;
  if (!response) return new ApiError("network", method);

  const result = apiFailureSchema.safeParse(response.data);
  return new ApiError(
    result.success ? "http" : "contract",
    method,
    response.status,
    requestId(response),
    retryAfter(response),
    result.data?.code,
    result.data?.errors,
  );
}

function trustedPath(path: string, method: Method) {
  if (
    !/^\/(?:[A-Za-z0-9_-]+\/)*[A-Za-z0-9_-]+$/.test(path) ||
    /[\r\n]/.test(path)
  ) {
    throw new ApiError("contract", method);
  }

  const url = new URL(prefix + path, window.location.origin);
  if (
    url.origin !== window.location.origin ||
    !url.pathname.startsWith(prefix + "/")
  ) {
    throw new ApiError("contract", method);
  }
  return url.pathname;
}

interface RequestOptions {
  signal?: AbortSignal;
  query?: Record<string, string | number | boolean>;
}

interface MutationOptions extends RequestOptions {
  body?: unknown;
  ifMatch?: string;
  idempotencyKey?: string;
  receiptOnly?: boolean;
}

async function send<T>(
  method: Method,
  path: string,
  schema: z.ZodType<T>,
  options: MutationOptions,
): Promise<ApiResult<T>> {
  const url = new URL(
    trustedPath(path, method),
    window.location.origin,
  ).toString();
  let response: AxiosResponse;
  try {
    response = await transport.request({
      url,
      method,
      signal: options.signal,
      params: options.query,
      data: method === "GET" ? undefined : options.body,
      headers: {
        "If-Match": options.ifMatch,
        "Idempotency-Key": options.idempotencyKey,
        "X-Idempotency-Recovery": options.receiptOnly ? "1" : undefined,
      },
    });
  } catch (error) {
    throw normalize(error, method);
  }

  serverClock.observe(response.headers.date);
  const result = schema.safeParse(response.data);
  const accepted = method === "GET" ? [200] : [200, 201, 202];
  if (!accepted.includes(response.status) || !result.success) {
    // The parse failure is the one fact a screenshot cannot show: the screen will say the answer did not match what
    // it can read, and this line says what about it did not, with the status, where a trace or a console can find it.
    if (!result.success) {
      console.warn(
        `[api] contract rejection on ${method} ${path} (${response.status}): ${JSON.stringify(result.error.issues)}`,
      );
    }
    throw new ApiError(
      "contract",
      method,
      response.status,
      requestId(response),
    );
  }
  const { etag, location } = response.headers;
  return {
    body: result.data,
    status: response.status,
    requestId: requestId(response),
    etag: typeof etag === "string" ? etag : undefined,
    location: typeof location === "string" ? location : undefined,
  };
}

/**
 * Whether a value is a Blob, without asking which realm made it.
 *
 * `instanceof Blob` is a question about the constructor that built the value, and a Blob from another realm - the one
 * axios builds under jsdom, a worker's, an iframe's - is a Blob that answers false. The tag is the value's own, so it
 * survives the boundary. This is the only clause: measured here, a Blob in this environment has the tag and a `type`
 * but no `arrayBuffer` at all, so a shape check beside it would be a clause that never runs.
 */
export function isBlob(value: unknown): value is Blob {
  return Object.prototype.toString.call(value) === "[object Blob]";
}

/**
 * Whether a value can be read as text, which is what the failed-binary branch needs to know.
 *
 * It used to ask `instanceof Blob`, and that is a question about the constructor that built the value rather than about
 * what the branch is going to do with it - call `text()` and parse the answer as the server's failure body. The two
 * environments the suite runs in disagree about the body they hand back: under jsdom it is a `Blob`, and in CI it is
 * something with a `text` method that is not tagged `[object Blob]`. A predicate that asks about identity answers "no"
 * there, the branch skips the parse, and the server's `code` and field errors are replaced by a contract rejection -
 * "something went wrong" instead of "this is why". Asking about the capability is true in both. #298
 */
export function canReadAsText(
  value: unknown,
): value is { text: () => Promise<string> } {
  return (
    value !== null &&
    (typeof value === "object" || typeof value === "function") &&
    typeof (value as { text?: unknown }).text === "function"
  );
}

export const api = {
  get<T>(
    path: string,
    schema: z.ZodType<ApiSuccess<T>>,
    options: RequestOptions = {},
  ) {
    return send("GET", path, schema, options);
  },
  list<T>(
    path: string,
    schema: z.ZodType<PaginatedSuccess<T>>,
    options: RequestOptions = {},
  ) {
    return send("GET", path, schema, options);
  },
  mutate<T>(
    method: Exclude<Method, "GET">,
    path: string,
    schema: z.ZodType<ApiSuccess<T>>,
    options: MutationOptions = {},
  ) {
    return send(method, path, schema, options);
  },
  async binary(
    path: string,
    options: RequestOptions & { allowedMimeTypes: readonly string[] },
  ): Promise<ApiBinaryResult> {
    const url = new URL(
      trustedPath(path, "GET"),
      window.location.origin,
    ).toString();
    let response: AxiosResponse<Blob>;
    try {
      response = await transport.request({
        url,
        method: "GET",
        signal: options.signal,
        params: options.query,
        responseType: "blob",
      });
    } catch (error) {
      if (axios.isAxiosError(error) && canReadAsText(error.response?.data)) {
        try {
          const parsed = apiFailureSchema.safeParse(
            JSON.parse(await error.response.data.text()),
          );
          if (parsed.success) {
            throw new ApiError(
              "http",
              "GET",
              error.response.status,
              requestId(error.response),
              retryAfter(error.response),
              parsed.data.code,
              parsed.data.errors,
            );
          }
        } catch (parseError) {
          if (parseError instanceof ApiError) throw parseError;
        }
      }
      throw normalize(error, "GET");
    }
    const contentType = response.headers["content-type"];
    const mimeType =
      typeof contentType === "string"
        ? contentType.split(";")[0]?.trim()
        : undefined;
    if (
      response.status !== 200 ||
      !isBlob(response.data) ||
      !options.allowedMimeTypes.includes(mimeType ?? "")
    ) {
      throw new ApiError(
        "contract",
        "GET",
        response.status,
        requestId(response),
      );
    }
    return {
      body: response.data,
      mimeType: mimeType!,
      requestId: requestId(response),
    };
  },
  async bootstrapCsrf(): Promise<void> {
    try {
      const response = await transport.get(
        new URL(csrfPath, window.location.origin).toString(),
      );
      if (response.status !== 204) {
        throw new ApiError(
          "contract",
          "GET",
          response.status,
          requestId(response),
        );
      }
    } catch (error) {
      throw error instanceof ApiError ? error : normalize(error, "GET");
    }
  },
};

export function shouldRetryRead(failureCount: number, error: unknown) {
  return (
    failureCount < 2 &&
    error instanceof ApiError &&
    error.method === "GET" &&
    (error.retryAfterMs ?? 0) < timeout &&
    (error.kind === "network" ||
      error.kind === "timeout" ||
      (error.kind === "http" && (error.status === 429 || error.status === 503)))
  );
}

export function getReadRetryDelay(attempt: number, error: unknown) {
  const jitter = Math.random() * 250;
  const delay = error instanceof ApiError ? error.retryAfterMs : undefined;
  return delay === undefined ? 500 * 2 ** attempt + jitter : delay;
}
