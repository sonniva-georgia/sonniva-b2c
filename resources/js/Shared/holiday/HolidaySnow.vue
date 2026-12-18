<script setup>
import { onMounted, ref, watch } from 'vue'
import { usePreferredReducedMotion, useRafFn, useWindowSize } from '@vueuse/core'

const reducedMotion = usePreferredReducedMotion()
const { width, height } = useWindowSize()

const canvas = ref(null)
let ctx = null
let flakes = []

const random = (min, max) => min + Math.random() * (max - min)

const createFlake = (y = -20) => ({
    x: random(0, width.value),
    y,
    radius: random(1.1, 3.9),
    speed: random(22, 80),
    phase: random(0, 6.28),
    alpha: random(0.45, 0.93),
    isStar: Math.random() < 0.15,
    spin: random(-0.5, 0.5),
})

const createFlakes = () => {
    const count = width.value < 700 ? 35 : 75
    flakes = Array.from({ length: count }, () => createFlake(random(0, height.value)))
}

const resizeCanvas = () => {
    const pixelRatio = Math.min(window.devicePixelRatio || 1, 2)
    canvas.value.width = width.value * pixelRatio
    canvas.value.height = height.value * pixelRatio
    ctx.setTransform(pixelRatio, 0, 0, pixelRatio, 0, 0)
}

const drawStar = (radius) => {
    ctx.strokeStyle = '#fff'
    ctx.lineWidth = 1.1
    for (let i = 0; i < 6; i++) {
        ctx.rotate(Math.PI / 3)
        ctx.beginPath()
        ctx.moveTo(0, 0)
        ctx.lineTo(0, -radius * 2.3)
        ctx.moveTo(0, -radius * 1.25)
        ctx.lineTo(-radius * 0.6, -radius * 1.8)
        ctx.moveTo(0, -radius * 1.25)
        ctx.lineTo(radius * 0.6, -radius * 1.8)
        ctx.stroke()
    }
}

const drawFlake = (flake, timestamp) => {
    ctx.save()
    ctx.translate(flake.x, flake.y)
    ctx.globalAlpha = flake.alpha
    ctx.shadowColor = '#557da675'
    ctx.shadowBlur = 2
    if (flake.isStar) {
        ctx.rotate(flake.phase + timestamp * 0.0004 * flake.spin)
        drawStar(flake.radius)
    } else {
        ctx.fillStyle = '#fff'
        ctx.beginPath()
        ctx.arc(0, 0, flake.radius, 0, Math.PI * 2)
        ctx.fill()
    }
    ctx.restore()
}

const { pause, resume } = useRafFn(({ delta, timestamp }) => {
    const seconds = Math.min(delta / 1000, 0.05)
    ctx.clearRect(0, 0, width.value, height.value)

    flakes.forEach((flake, index) => {
        flake.y += flake.speed * seconds
        flake.x += Math.sin(timestamp * 0.001 + flake.phase) * 15 * seconds

        if (flake.y > height.value + 15 || flake.x < -20 || flake.x > width.value + 20) {
            flakes[index] = createFlake()
            return
        }
        drawFlake(flake, timestamp)
    })
}, { immediate: false })

onMounted(() => {
    ctx = canvas.value.getContext('2d')
    resizeCanvas()
    createFlakes()

    watch([width, height], resizeCanvas)
    watch(width, createFlakes)
    watch(reducedMotion, () => {
        if (reducedMotion.value !== 'reduce') {
            resume()
        } else {
            pause()
        }
    }, { immediate: true })
})
</script>

<template>
    <canvas
        ref="canvas"
        v-show="reducedMotion !== 'reduce'"
        class="fixed inset-0 w-full h-full pointer-events-none z-[9990]"
        aria-hidden="true"
    />
</template>
