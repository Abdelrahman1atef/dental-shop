import axios, { type AxiosResponse } from "axios";
import { z } from "zod";
import { localization } from "@/core/localization";

const prefix = "/api/v1";
const csrfPath = "/sanctum/customer/csrf-cookie";
const timeout = 30_000;
let customerCookieMutationQueue: Promise<void> = Promise.resolve();

/** Serializes customer requests whose responses can set or clear session cookies. */
export function runCustomerCookieMutation<T>(
  isCurrent: () => boolean,
  operation: () => Promise<T>,
): Promise<T | undefined> {
  const result = customerCookieMutationQueue.then(async () => {
    if (!isCurrent()) return undefined;
    return operation();
  });
  customerCookieMutationQueue = result.then(
    () => undefined,
    () => undefined,
  );
  return result;
}

const transport = axios.create({
  timeout,
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: "XSRF-TOKEN",
  xsrfHeaderName: "X-XSRF-TOKEN",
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
  bearerToken?: string;
  customerCsrf?: string;
  identityProof?: string;
}

async function send<T>(
  method: Method,
  path: string,
  schema: z.ZodType<T>,
  options: MutationOptions,
): Promise<ApiResult<T>> {
  const url = trustedPath(path, method);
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
        Authorization: options.bearerToken
          ? `Bearer ${options.bearerToken}`
          : undefined,
        "X-Customer-CSRF": options.customerCsrf,
        "X-Customer-Identity-Proof": options.identityProof,
      },
    });
  } catch (error) {
    throw normalize(error, method);
  }

  const result = schema.safeParse(response.data);
  const accepted = method === "GET" ? [200] : [200, 201, 202];
  if (!accepted.includes(response.status) || !result.success) {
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
  async bootstrapCsrf(): Promise<void> {
    try {
      const response = await transport.get(csrfPath);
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

/**
 * The CSRF proof a customer's unsafe call has to carry.
 *
 * Reads the cookie, and if the browser has not been given one, asks the CSRF
 * endpoint to set it and reads again. One place, so a new unsafe call cannot
 * invent its own sequence or forget it.
 */
export async function customerCsrfProof(): Promise<string | undefined> {
  let proof = readCustomerCsrfCookie();
  if (proof === undefined) {
    await api.bootstrapCsrf();
    proof = readCustomerCsrfCookie();
  }
  return proof;
}

export function readCustomerCsrfCookie() {
  const name = "__Host-dental-customer-csrf=";
  const item = document.cookie
    .split(";")
    .map((value) => value.trim())
    .find((value) => value.startsWith(name));
  return item ? decodeURIComponent(item.slice(name.length)) : undefined;
}

export async function exchangeIdentity<T>(
  path: string,
  schema: z.ZodType<ApiSuccess<T>>,
  token: string,
  options: MutationOptions = {},
) {
  // Identity exchange and synchronization contracts require an explicit JSON
  // object even when they have no operation-specific payload. Keep explicit
  // registration/profile bodies byte-for-byte equivalent at the JSON layer.
  return api.mutate("POST", path, schema, {
    ...options,
    body: options.body ?? {},
    bearerToken: token,
  });
}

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
