import { defineConfig } from "@playwright/test";

const url = "http://127.0.0.1:5175";
export default defineConfig({
  testDir: "./e2e",
  use: { baseURL: url },
  webServer: { command: "npm run dev", url },
});
