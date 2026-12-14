import { fileURLToPath } from "node:url";
import { defineConfig } from "vitest/config";
import { loadEnv } from "vite";
import react from "@vitejs/plugin-react";
import tailwindcss from "@tailwindcss/vite";

export default defineConfig(({ mode }) => ({
  plugins: [react(), tailwindcss()],
  resolve: { alias: { "@": fileURLToPath(new URL("./src", import.meta.url)) } },
  server: {
    host: "127.0.0.1",
    port: 5174,
    strictPort: true,
    proxy: {
      "^/(?:api/v1(?:/|$)|sanctum/admin/csrf-cookie$)": {
        target:
          loadEnv(mode, process.cwd(), "API_PROXY_").API_PROXY_TARGET ??
          "http://127.0.0.1:8000",
      },
    },
  },
  test: {
    environment: "jsdom",
    include: ["src/**/*.test.{ts,tsx}"],
    setupFiles: ["src/test/setup.ts"],
    // A spy left in place by one test used to be visible to the next. Restoring after every test makes a leak fail in
    // the test that caused it rather than in whichever case reads the call list first.
    restoreMocks: true,
  },
}));
