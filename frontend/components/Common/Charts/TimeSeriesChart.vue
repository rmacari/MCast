<template>
    <canvas ref="$canvas">
        <slot>
            <chart-alt-values
                v-if="alt && alt.length > 0"
                :alt="alt"
            />
        </slot>
    </canvas>
</template>

<script setup lang="ts">
import { computed, useTemplateRef } from "vue";
import ChartAltValues from "~/components/Common/Charts/ChartAltValues.vue";
import useChart, { ChartProps } from "~/functions/useChart";
import { useTranslate } from "~/vendor/gettext";
import { useLuxon } from "~/vendor/luxon";

interface TimeSeriesChartProps extends ChartProps<"line"> {
    tz?: string;
}

const props = withDefaults(defineProps<TimeSeriesChartProps>(), {
    tz: "UTC",
});

const $canvas = useTemplateRef("$canvas");

const { $gettext } = useTranslate();
const { DateTime } = useLuxon();

useChart<"line">(
    props,
    $canvas,
    computed(() => ({
        type: "line",
        options: {
            datasets: {
                line: {
                    spanGaps: true,
                    showLine: true,
                    tension: 0.4,
                    fill: "origin",
                    borderWidth: 2.5,
                    borderColor: "#FF5A1F",
                    backgroundColor: "rgba(255, 90, 31, 0.16)",
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    pointBackgroundColor: "#FF5A1F",
                },
            },
            plugins: {
                zoom: {
                    // Container for pan options
                    pan: {
                        enabled: true,
                        mode: "x",
                    },
                    limits: {
                        x: {
                            max: Number(
                                DateTime.local({ zone: props.tz }).toMillis(),
                            ),
                        },
                    },
                },
                tooltip: {
                    intersect: false,
                    mode: "index",
                    callbacks: {
                        title: (ctx) => {
                            const title: string[] = [];

                            ctx.forEach((ctxRow) => {
                                if (ctxRow.parsed.x === null) {
                                    return;
                                }

                                title.push(
                                    DateTime.fromMillis(ctxRow.parsed.x)
                                        .setZone(props.tz)
                                        ?.toLocaleString(DateTime.DATE_SHORT),
                                );
                            });

                            return title.join(", ");
                        },
                        label: (ctx) => {
                            let label = ctx.dataset.label || "";
                            if (ctx.parsed.y === null) {
                                return label;
                            }

                            if (label) {
                                label += ": ";
                            }

                            label += ctx.parsed.y.toFixed(2);

                            return label;
                        },
                    },
                },
            },
            scales: {
                x: {
                    type: "time",
                    display: true,
                    max: Number(DateTime.local({ zone: props.tz }).toMillis()),
                    adapters: {
                        date: {
                            setZone: true,
                            zone: props.tz,
                        },
                    },
                    time: {
                        unit: "day",
                    },
                    grid: {
                        display: false,
                    },
                    ticks: {
                        source: "auto",
                        autoSkip: true,
                        maxTicksLimit: 5,
                        maxRotation: 0,
                    },
                },
                y: {
                    display: true,
                    grid: {
                        color: "rgba(148, 163, 184, 0.15)",
                    },
                    title: {
                        display: true,
                        text: $gettext("Listeners"),
                    },
                    min: 0,
                },
            },
        },
    })),
);
</script>
