<script setup>
const icicles = Array.from({ length: 40 }, (_, i) => ({
    left: `${(i * 2.54).toFixed(2)}%`,
    height: `${7 + (i * 13) % 17}px`,
    transform: `rotate(${(i % 3 - 1) * 7}deg)`,
}))

const wires = Array.from({ length: 12 }, (_, i) => ({ left: `${(i * 100 / 12).toFixed(2)}%` }))

const lights = Array.from({ length: 57 }, (_, i) => {
    const left = i * 100 / 57
    const wave = Math.sin((left * 12 / 100) % 1 * Math.PI)

    return {
        left: `${left.toFixed(2)}%`,
        top: `${(7 + wave * 15).toFixed(2)}px`,
        animationDelay: `${(-(i % 9) * 0.29).toFixed(2)}s`,
    }
})

const ornaments = [
    { left: 3.6, type: 'gold' },
    { left: 24, type: 'red' },
    { left: 31, type: 'star' },
    { left: 65, type: 'red' },
    { left: 74, type: 'star' },
    { left: 92, type: 'star' },
    { left: 98, type: 'gold' },
].map(({ left, type }, i) => ({
    type,
    style: {
        left: `${left}%`,
        height: `${20 + (i * 9) % 25}px`,
        animationDelay: `${(-i * 0.6).toFixed(1)}s`,
        '--size': `${27 + (i % 3) * 3}px`,
    },
}))
</script>

<template>
    <div class="decoration" aria-hidden="true">
        <i class="snow-cap" />
        <i v-for="(style, i) in icicles" :key="`icicle-${i}`" class="icicle" :style="style" />
        <i v-for="(style, i) in wires" :key="`wire-${i}`" class="wire" :style="style" />
        <i v-for="(style, i) in lights" :key="`light-${i}`" class="light" :style="style" />
        <i
            v-for="(ornament, i) in ornaments"
            :key="`ornament-${i}`"
            class="ornament"
            :class="ornament.type"
            :style="ornament.style"
        />
    </div>
</template>

<style scoped>
.decoration {
    position: absolute;
    inset: 0;
    overflow-x: clip;
    overflow-y: visible;
    pointer-events: none;
    z-index: 5;
}

.snow-cap {
    position: absolute;
    top: -4px;
    left: 0;
    right: 0;
    height: 15px;
    background:
        radial-gradient(ellipse at 16% 30%, #fff 0 49%, transparent 53%) 0 0 / 39px 17px,
        radial-gradient(ellipse at 60% 18%, #fff 0 44%, transparent 48%) 0 2px / 58px 18px,
        linear-gradient(#fff 0 50%, #d5e2fc 80%, transparent 100%);
    filter: drop-shadow(0 2px 2px #637baf60);
}

.icicle {
    position: absolute;
    top: 5px;
    width: 8px;
    border-radius: 40% 40% 70% 70%;
    background: linear-gradient(90deg, #e6effc, #fff 45%, #bacfee);
    box-shadow: 0 1px 3px #0001;
}

.wire {
    position: absolute;
    top: 5px;
    width: calc(100% / 12);
    height: 17px;
    border-bottom: 1px solid #c2a54f;
    border-radius: 0 0 50% 50%;
    opacity: 0.85;
}

.light {
    position: absolute;
    width: 7px;
    height: 9px;
    border-radius: 50% 50% 65% 65%;
    background: #fff8c5;
    box-shadow: 0 0 6px 2px #fff0bb, 0 0 16px 5px #ffad20;
    animation: glow 2.7s ease-in-out infinite alternate;
}

.ornament {
    position: absolute;
    top: 9px;
    width: 1px;
    background: linear-gradient(#f9d67c, #b07a22);
    transform-origin: top;
    animation: sway 5s ease-in-out infinite alternate;
}

.ornament::before {
    content: '';
    position: absolute;
    top: calc(100% - 4px);
    left: -3px;
    width: 7px;
    height: 5px;
    background: linear-gradient(90deg, #9b6416, #ffe8a4, #9b6416);
    border-radius: 2px;
    z-index: 2;
}

.ornament::after {
    content: '';
    position: absolute;
    top: 100%;
    left: 50%;
    transform: translateX(-50%);
    width: var(--size);
    height: var(--size);
    border-radius: 50%;
    border: 1px solid #fff3;
    background:
        radial-gradient(circle at 32% 24%, #fff8b7 0 3%, transparent 15%),
        linear-gradient(125deg, transparent 33%, #ffffff45 49%, transparent 59%),
        radial-gradient(circle at 35% 30%, var(--light), var(--base) 60%, var(--dark) 100%);
    box-shadow: inset 0 -3px 5px #0004, 0 3px 4px #0003;
}

.gold {
    --light: #ffe49b;
    --base: #d59e2d;
    --dark: #835514;
}

.red {
    --light: #ff7a71;
    --base: #c61521;
    --dark: #6f0715;
}

.star::before {
    display: none;
}

.star::after {
    content: '✦';
    width: auto;
    height: auto;
    border: none;
    background: none;
    box-shadow: none;
    color: #ffdf83;
    font-size: 33px;
    font-style: normal;
    line-height: 1;
    text-shadow: 0 0 8px #ffb629, 0 2px 2px #755002;
}

@keyframes glow {
    from { opacity: 0.5; }
    to { opacity: 1; }
}

@keyframes sway {
    from { transform: rotate(-5deg); }
    to { transform: rotate(5deg); }
}

@media (max-width: 700px) {
    .snow-cap { height: 10px; }
    .wire { opacity: 0.78; }
    .ornament { display: none; }
}

@media (prefers-reduced-motion: reduce) {
    .light, .ornament { animation: none; }
}
</style>
