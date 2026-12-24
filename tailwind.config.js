import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './app/Livewire/**/*.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
                display: ['"Bricolage Grotesque"', 'Figtree', ...defaultTheme.fontFamily.sans],
                mono: ['"JetBrains Mono"', ...defaultTheme.fontFamily.mono],
            },

            // Admin dashboard palette.
            colors: {
                ink: '#17131F',
                mist: '#F4F3F7',
                line: '#E6E4EE',
                volt: {
                    DEFAULT: '#6246EA',
                    soft: '#EEEBFD',
                },
                pine: '#1F9D6E',
                coral: '#E5484D',
            },

            keyframes: {
                draw: {
                    from: { strokeDashoffset: '1' },
                    to: { strokeDashoffset: '0' },
                },
                rise: {
                    from: { opacity: '0', transform: 'translateY(6px)' },
                    to: { opacity: '1', transform: 'translateY(0)' },
                },
            },
            animation: {
                draw: 'draw 1.2s cubic-bezier(.4,0,.2,1) both',
                rise: 'rise .5s ease-out both',
            },
        },
    },

    plugins: [forms],
};
