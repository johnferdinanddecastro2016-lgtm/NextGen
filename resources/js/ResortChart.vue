<script setup>
import { onMounted, onBeforeUnmount, watch, ref } from "vue";
import Chart from "chart.js/auto";
const props = defineProps({
    rows: { type: Array, default: () => [] },
    title: { type: String, default: "Activity" },
});
const canvas = ref(null);
let chart;
function render() {
    chart?.destroy();
    chart = new Chart(canvas.value, {
        type: "bar",
        data: {
            labels: props.rows.map((r) => r.date),
            datasets: [
                {
                    label: props.title,
                    data: props.rows.map((r) => Number(r.total)),
                    backgroundColor: "#357c70",
                    borderRadius: 5,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true } },
        },
    });
}
onMounted(render);
watch(() => props.rows, render);
onBeforeUnmount(() => chart?.destroy());
</script>
<template>
    <div class="h-56">
        <canvas ref="canvas" role="img" :aria-label="title"></canvas>
    </div>
</template>
