import defaultTheme from 'tailwindcss/defaultTheme';
import defaultColors from 'tailwindcss/colors';
import forms from '@tailwindcss/forms';

// Colours come from the CSS variables in resources/views/partials/theme.blade.php, so
// utilities like bg-white or text-gray-700 follow the light/dark theme. The palette
// families listed there are the only ones remapped.
const families = ['gray', 'red', 'orange', 'amber', 'yellow', 'green', 'emerald', 'teal', 'sky', 'blue', 'indigo', 'violet', 'purple', 'pink'];
const shades = ['50', '100', '200', '300', '400', '500', '600', '700', '800', '900', '950'];
const themed = (name) => `rgb(var(--c-${name}) / <alpha-value>)`;

const colors = { white: themed('white') };
for (const family of families) {
    colors[family] = Object.fromEntries(shades.map((shade) => [shade, themed(`${family}-${shade}`)]));
}

// Text in the lightest shades only ever sits on a dark or saturated background, and
// white text sits on a solid accent: both stay as they are in either theme.
const textColor = { white: '#fff' };
for (const family of families) {
    textColor[family] = { ...colors[family] };
    for (const shade of family === 'gray' ? ['50', '100', '200'] : ['50', '100', '200', '300']) {
        textColor[family][shade] = defaultColors[family][shade];
    }
}

// Solid fills behind white text: dark grays become a raised gray rather than flipping to
// near-white, and saturated colours keep their light-theme value.
const backgroundColor = {};
for (const family of families) {
    backgroundColor[family] = { ...colors[family] };
    for (const shade of ['600', '700', '800', '900', '950']) {
        backgroundColor[family][shade] = family === 'gray'
            ? (shade === '950' ? themed('gray-950') : `rgb(var(--s-gray-${shade}) / <alpha-value>)`)
            : defaultColors[family][shade];
    }
}

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors,
            textColor,
            backgroundColor,
        },
    },

    plugins: [forms],
};
