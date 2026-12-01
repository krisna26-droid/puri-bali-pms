<template>
  <section class="not-found">
    <h1>404 — Page Not Found</h1>
    <p>The requested route does not exist in the Wave 0 application shell.</p>
    <RouterLink to="/" class="back-link">Return to System Health</RouterLink>
  </section>
</template>

<script setup>
import { RouterLink } from 'vue-router';
</script>

<style scoped>
.not-found { background: var(--color-bg-surface); border: 1px solid var(--color-border); border-radius: var(--radius-md); padding: 24px; max-width: 560px; }
h1 { margin: 0 0 8px; color: var(--color-primary); font-size: 20px; }
p { margin: 0 0 14px; color: var(--color-text-muted); }
.back-link { color: var(--color-primary); font-weight: 600; }
</style>
