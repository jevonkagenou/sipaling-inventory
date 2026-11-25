<script setup lang="ts">
import { computed } from 'vue'
import { Lock } from 'lucide-vue-next'

defineOptions({
  inheritAttrs: false,
})

const props = withDefaults(
  defineProps<{
    modelValue: number | string | null | undefined
    id?: string
    name?: string
    placeholder?: string
    disabled?: boolean
    readonly?: boolean
    locked?: boolean
    required?: boolean
    min?: number | string
    step?: number | string
    showPreview?: boolean
    inputClass?: string
  }>(),
  {
    placeholder: '0',
    disabled: false,
    readonly: false,
    locked: false,
    required: false,
    min: 0,
    step: 1,
    showPreview: true,
    inputClass: '',
  },
)

const emit = defineEmits<{
  (e: 'update:modelValue', value: number | string): void
}>()

const numericDisplay = computed(() => {
  if (props.modelValue === '' || props.modelValue === null || props.modelValue === undefined) {
    return ''
  }
  const str = String(props.modelValue)
  if (/^\d+\.00$/.test(str)) {
    return str.slice(0, -3)
  }
  return str
})

const formattedRupiahPreview = computed(() => {
  const num = Number(props.modelValue)
  if (!props.modelValue && props.modelValue !== 0) return ''
  if (isNaN(num)) return ''
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(num)
})

function onInput(event: Event) {
  const raw = (event.target as HTMLInputElement).value
  if (raw === '') {
    emit('update:modelValue', '')
    return
  }
  const parsed = Number(raw)
  emit('update:modelValue', isNaN(parsed) ? raw : parsed)
}
</script>

<template>
  <div>
    <div
      :class="[
        'flex h-9 w-full items-center overflow-hidden rounded-xl border transition-all',
        locked || disabled
          ? 'border-slate-200 bg-slate-100/90 dark:border-slate-800 dark:bg-slate-800/80'
          : 'border-slate-200 bg-white focus-within:border-[#2563EB] focus-within:ring-2 focus-within:ring-[#2563EB]/15 dark:border-slate-800 dark:bg-slate-900 dark:focus-within:border-blue-500 dark:focus-within:ring-blue-500/20',
      ]"
    >
      <span
        :class="[
          'flex h-full items-center border-r px-2.5 text-[11px] font-bold select-none shrink-0',
          locked || disabled
            ? 'border-slate-200 bg-slate-200/60 text-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400'
            : 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-800 dark:bg-slate-800/80 dark:text-slate-300',
        ]"
      >
        Rp
      </span>
      <input
        :id="id"
        :name="name"
        type="number"
        :min="min"
        :step="step"
        :value="numericDisplay"
        :disabled="disabled"
        :readonly="readonly"
        :required="required"
        :placeholder="placeholder"
        @input="onInput"
        :class="[
          'h-full w-full min-w-0 border-0 bg-transparent px-2.5 py-1.5 text-xs sm:text-sm tabular-nums focus:outline-none focus:ring-0',
          locked || disabled
            ? 'text-slate-600 cursor-not-allowed dark:text-slate-300'
            : 'text-slate-900 dark:text-white',
          inputClass,
        ]"
      />
      <Lock
        v-if="locked"
        class="mr-2.5 h-3.5 w-3.5 shrink-0 text-slate-400 pointer-events-none"
      />
    </div>
    <p
      v-if="showPreview && formattedRupiahPreview"
      class="mt-1 text-[11px] font-medium text-[#10B981] dark:text-emerald-400 tabular-nums"
    >
      {{ formattedRupiahPreview }}
    </p>
  </div>
</template>
