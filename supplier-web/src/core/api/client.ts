import axios from "axios";
import { z } from "zod";
const client = axios.create({
  baseURL: "/api/v1/supplier/",
  timeout: 15000,
  withCredentials: false,
  withXSRFToken: false,
});
export class SupplierError extends Error {
  constructor(readonly status: number) {
    super("Supplier request failed");
  }
}
export async function request<T>(
  key: string,
  schema: z.ZodType<T>,
  options:
    { page: number; signal: AbortSignal } | { body: unknown; intent: string },
): Promise<T> {
  const write = "body" in options;
  try {
    const response = await client.request({
      url: "submissions",
      method: write ? "POST" : "GET",
      headers: {
        Authorization: "Bearer " + key,
        Accept: "application/json",
        "Idempotency-Key": write ? options.intent : undefined,
      },
      params: write ? undefined : { page: options.page },
      data: write ? options.body : undefined,
      signal: write ? undefined : options.signal,
    });
    if (response.status !== (write ? 201 : 200)) throw new SupplierError(0);
    return schema.parse(response.data);
  } catch (error) {
    throw new SupplierError(
      axios.isAxiosError(error) ? (error.response?.status ?? 0) : 0,
    );
  }
}
