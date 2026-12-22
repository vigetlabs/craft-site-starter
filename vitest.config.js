import { defineConfig } from 'vitest/config'

// Separate from vite.config.js, which is for the dev server and the build
export default defineConfig({
  test: {
    environment: 'jsdom',
    include: ['src/**/*.test.js'],
  },
})
