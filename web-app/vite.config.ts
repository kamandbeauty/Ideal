import { defineConfig } from 'vite';
import tailwind from '@tailwindcss/vite';

export default defineConfig({
  base: './',
  plugins: [tailwind()],
  build: { manifest: true, outDir: '../wordpress-plugin/assets/app', emptyOutDir: true },
});
