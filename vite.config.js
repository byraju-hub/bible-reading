import { defineConfig } from 'vite';
import { svelte } from '@sveltejs/vite-plugin-svelte';

export default defineConfig({
  base: './',
  plugins: [svelte()],
  server: {
    // 개발 중 API 는 php -S 127.0.0.1:8090 -t build/br 로 띄운 서버로 보낸다
    proxy: { '/api': 'http://127.0.0.1:8090' },
  },
});
