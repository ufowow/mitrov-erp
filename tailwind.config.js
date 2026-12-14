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
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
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
