import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    // Тёмная тема — переключателем (спека §8), класс `.dark` на <html>, не media-режим ОС.
    darkMode: 'class',

    theme: {
        extend: {
            fontFamily: {
                // MITROV §4: Inter с кириллицей.
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
            },
            // Токены MITROV §2: значения берутся из CSS-переменных app.css,
            // тёмная тема переопределяет переменные, классы не меняются.
            colors: {
                brand: {
                    orange: 'rgb(var(--c-brand) / <alpha-value>)',
                    'orange-hover': 'rgb(var(--c-brand-hover) / <alpha-value>)',
                    'orange-pressed': 'rgb(var(--c-brand-pressed) / <alpha-value>)',
                    tint: 'rgb(var(--c-brand-tint) / <alpha-value>)',
                },
                nav: {
                    bg: 'rgb(var(--c-nav-bg) / <alpha-value>)',
                    active: 'rgb(var(--c-nav-active) / <alpha-value>)',
                    text: 'rgb(var(--c-nav-text) / <alpha-value>)',
                    muted: 'rgb(var(--c-nav-muted) / <alpha-value>)',
                },
                surface: {
                    app: 'rgb(var(--c-surface-app) / <alpha-value>)',
                    card: 'rgb(var(--c-surface-card) / <alpha-value>)',
                    hover: 'rgb(var(--c-surface-hover) / <alpha-value>)',
                },
                ink: {
                    DEFAULT: 'rgb(var(--c-ink) / <alpha-value>)',
                    secondary: 'rgb(var(--c-ink-secondary) / <alpha-value>)',
                },
                line: {
                    DEFAULT: 'rgb(var(--c-line) / <alpha-value>)',
                    input: 'rgb(var(--c-input-border) / <alpha-value>)',
                },
                status: {
                    success: 'rgb(var(--c-status-success) / <alpha-value>)',
                    danger: 'rgb(var(--c-status-danger) / <alpha-value>)',
                    warning: 'rgb(var(--c-status-warning) / <alpha-value>)',
                    info: 'rgb(var(--c-status-info) / <alpha-value>)',
                    process: 'rgb(var(--c-status-process) / <alpha-value>)',
                    muted: 'rgb(var(--c-status-muted) / <alpha-value>)',
                },
            },
            // Боковая панель включается от 900 px (спека §8 «Навигация»);
            // bs (before-sidebar) заменяет lg только в разметке навигации.
            screens: {
                bs: '900px',
            },
        },
    },

    plugins: [forms],
};
