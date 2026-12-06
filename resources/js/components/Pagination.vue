<template>
    <div v-if="page && page.last_page > 1" class="no-print mt-3 flex items-center justify-center gap-2 text-sm">
        <button class="btn-secondary btn-sm" :disabled="page.current_page <= 1" @click="emit('page', page.current_page - 1)">‹</button>
        <span>{{ page.current_page }} / {{ page.last_page }}</span>
        <button class="btn-secondary btn-sm" :disabled="page.current_page >= page.last_page" @click="emit('page', page.current_page + 1)">›</button>
    </div>
</template>
<script setup>
defineProps({ page: Object });
const emit = defineEmits(['page']);
</script>
