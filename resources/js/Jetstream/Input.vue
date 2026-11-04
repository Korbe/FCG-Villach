<template>
    <input class="border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white focus:border-brand-primary-300 focus:ring-3 focus:ring-brand-primary-200/50 rounded-md shadow-xs" :value="modelValue" @input="$emit('update:modelValue', $event.target.value)" ref="input">
</template>

<script>
    import { defineComponent } from 'vue'

    export default defineComponent({
        props: ['modelValue'],

        emits: ['update:modelValue'],

        methods: {
            focus() {
                this.$refs.input.focus()
            }
        }
    })
</script>
