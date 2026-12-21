<template>
    <div class="row g-3">
        <div :class="showTzSelect ? 'col-md-6' : 'col-md-12'">
            <label class="form-label" :for="`${id}_country`">
                {{ $gettext('Country') }}
            </label>
            <select
                :id="`${id}_country`"
                v-model="selectedCountry"
                class="form-select"
                @change="onCountryChange"
            >
                <option v-for="c in COUNTRIES" :key="c.code" :value="c.code">
                    {{ c.name }}
                </option>
                <option value="OTHER">{{ $gettext('Other / All Timezones (UTC)') }}</option>
            </select>
            <div v-if="!showTzSelect" class="form-text">
                {{ $gettext('Time zone automatically set to:') }} <code>{{ modelValue }}</code>
            </div>
        </div>

        <div v-if="showTzSelect" class="col-md-6">
            <label class="form-label" :for="id">
                {{ $gettext('Time Zone') }}
            </label>
            <select
                :id="id"
                :value="modelValue"
                class="form-select"
                @change="onTzChange"
            >
                <option v-for="tz in activeTimezones" :key="tz.value" :value="tz.value">
                    {{ tz.label }}
                </option>
            </select>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";

interface TzOption {
    value: string;
    label: string;
}

interface CountryEntry {
    code: string;
    name: string;
    zones: TzOption[];
}

const COUNTRIES: CountryEntry[] = [
    {
        code: "BR",
        name: "Brasil",
        zones: [
            { value: "America/Sao_Paulo", label: "Brasília / São Paulo / Sul / Sudeste / Nordeste (UTC-3)" },
            { value: "America/Manaus", label: "Manaus / Amazonas / Roraima / Rondônia (UTC-4)" },
            { value: "America/Cuiaba", label: "Cuiabá / Mato Grosso / MS (UTC-4)" },
            { value: "America/Rio_Branco", label: "Rio Branco / Acre (UTC-5)" },
            { value: "America/Noronha", label: "Fernando de Noronha (UTC-2)" },
        ],
    },
    {
        code: "PT",
        name: "Portugal",
        zones: [
            { value: "Europe/Lisbon", label: "Lisboa / Continente (UTC+0)" },
            { value: "Atlantic/Azores", label: "Açores (UTC-1)" },
        ],
    },
    {
        code: "US",
        name: "United States",
        zones: [
            { value: "America/New_York", label: "Eastern — New York / Miami (UTC-5)" },
            { value: "America/Chicago", label: "Central — Chicago / Dallas (UTC-6)" },
            { value: "America/Denver", label: "Mountain — Denver (UTC-7)" },
            { value: "America/Los_Angeles", label: "Pacific — Los Angeles (UTC-8)" },
        ],
    },
    { code: "AR", name: "Argentina", zones: [{ value: "America/Argentina/Buenos_Aires", label: "Buenos Aires (UTC-3)" }] },
    { code: "UY", name: "Uruguay", zones: [{ value: "America/Montevideo", label: "Montevideo (UTC-3)" }] },
    { code: "PY", name: "Paraguay", zones: [{ value: "America/Asuncion", label: "Asunción (UTC-4)" }] },
    { code: "CL", name: "Chile", zones: [{ value: "America/Santiago", label: "Santiago (UTC-4)" }] },
    { code: "CO", name: "Colombia", zones: [{ value: "America/Bogota", label: "Bogotá (UTC-5)" }] },
    { code: "MX", name: "México", zones: [
        { value: "America/Mexico_City", label: "Ciudad de México (UTC-6)" },
        { value: "America/Tijuana", label: "Tijuana / Pacífico (UTC-8)" },
    ]},
    { code: "ES", name: "España", zones: [{ value: "Europe/Madrid", label: "Madrid (UTC+1)" }] },
    { code: "GB", name: "United Kingdom", zones: [{ value: "Europe/London", label: "London (UTC+0)" }] },
    { code: "FR", name: "France", zones: [{ value: "Europe/Paris", label: "Paris (UTC+1)" }] },
    { code: "DE", name: "Germany", zones: [{ value: "Europe/Berlin", label: "Berlin (UTC+1)" }] },
    { code: "IT", name: "Italy", zones: [{ value: "Europe/Rome", label: "Rome (UTC+1)" }] },
    { code: "CA", name: "Canada", zones: [
        { value: "America/Toronto", label: "Toronto / Eastern (UTC-5)" },
        { value: "America/Vancouver", label: "Vancouver / Pacific (UTC-8)" },
    ]},
    { code: "JP", name: "Japan", zones: [{ value: "Asia/Tokyo", label: "Tokyo (UTC+9)" }] },
];

const props = defineProps<{
    id: string;
    modelValue: string | null | undefined;
}>();

const emit = defineEmits<{
    (e: "update:modelValue", value: string): void;
}>();

const findCountryByTz = (tz: string | null | undefined): string => {
    if (!tz) return "BR";
    const found = COUNTRIES.find((c) => c.zones.some((z) => z.value === tz));
    return found ? found.code : "OTHER";
};

const selectedCountry = ref<string>(findCountryByTz(props.modelValue));

const currentCountryObj = computed(() => COUNTRIES.find((c) => c.code === selectedCountry.value));

const activeTimezones = computed<TzOption[]>(() => {
    if (currentCountryObj.value) {
        return currentCountryObj.value.zones;
    }
    return [
        { value: "UTC", label: "UTC" },
        ...COUNTRIES.flatMap((c) => c.zones),
    ];
});

const showTzSelect = computed(() => {
    if (selectedCountry.value === "OTHER") return true;
    return (currentCountryObj.value?.zones.length ?? 0) > 1;
});

const onCountryChange = () => {
    const c = currentCountryObj.value;
    if (c && c.zones.length > 0) {
        emit("update:modelValue", c.zones[0].value);
    } else {
        emit("update:modelValue", "UTC");
    }
};

const onTzChange = (e: Event) => {
    const val = (e.target as HTMLSelectElement).value;
    emit("update:modelValue", val);
};

watch(
    () => props.modelValue,
    (val) => {
        if (val) {
            selectedCountry.value = findCountryByTz(val);
        }
    },
);

onMounted(() => {
    if (!props.modelValue || props.modelValue === "UTC") {
        const browserTz = Intl.DateTimeFormat().resolvedOptions().timeZone;
        const country = findCountryByTz(browserTz);
        if (country !== "OTHER") {
            selectedCountry.value = country;
            emit("update:modelValue", browserTz);
        }
    }
});
</script>
