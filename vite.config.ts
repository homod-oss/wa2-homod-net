import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import laravel from "laravel-vite-plugin";

export default defineConfig({
  plugins: [laravel({ input: ["resources/js/app.tsx"], refresh: true }), react()],
  server: { host: "0.0.0.0", port: 5173, strictPort: true },
  test: { exclude: ["payload/**", "node_modules/**"] },
});
