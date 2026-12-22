import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import withMT from '@material-tailwind/react/utils/withMT';
import plugin from 'tailwindcss/plugin';

const riyalSign = '"CornerTill Riyal Sign"';


/** @type {import('tailwindcss').Config} */
export default withMT({
  content: [
    './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
    './storage/framework/views/*.php',
    './resources/views/**/*.blade.php',
    './resources/js/**/*.tsx',
    "./node_modules/@material-tailwind/react/components/**/*.{js,ts,jsx,tsx}",
    "./node_modules/@material-tailwind/react/theme/components/**/*.{js,ts,jsx,tsx}",
  ],
  darkMode: 'class',

  theme: {
    extend: {
      // "CornerTill Riyal Sign" has only U+20C1 (see resources/css/app.css).
      // Keep it first in each stack, so the riyal sign always shows.
      // IBM Plex Sans Arabic comes after the Latin font: it shows only the Arabic letters.
      fontFamily: {
        sans: [riyalSign, 'Figtree Variable', 'IBM Plex Sans Arabic', ...defaultTheme.fontFamily.sans],
        serif: [riyalSign, 'Roboto Slab', 'IBM Plex Sans Arabic', 'serif'],
        body: [riyalSign, 'Roboto', 'IBM Plex Sans Arabic', 'sans-serif'],
      },
      colors: {
        // CornerTill logo colors.
        'brand': {
          ink: '#042f2e', // primary-950
          accent: '#0d9488', // primary-600 (DEFAULT)
        },
        'primary': {
          50: '#f0fdfa',
          100: '#ccfbf1',
          200: '#99f6e4',
          300: '#5eead4',
          400: '#2dd4bf',
          500: '#14b8a6',
          600: '#0d9488',
          DEFAULT: '#0d9488',
          700: '#0f766e',
          800: '#115e59',
          900: '#134e4a',
          950: '#042f2e',
        },
        'secondary': {
          50: '#fffbeb',
          100: '#fef3c7',
          200: '#fde68a',
          300: '#fcd34d',
          400: '#fbbf24',
          500: '#f59e0b',
          DEFAULT: '#f59e0b',
          600: '#d97706',
          700: '#b45309',
          800: '#92400e',
          900: '#78350f',
          950: '#451a03',
        },
        'danger': {
          50: '#fef2f2',
          100: '#fee2e2',
          200: '#fecaca',
          300: '#fca5a5',
          400: '#f87171',
          500: '#ef4444',
          600: '#dc2626',
          DEFAULT: '#dc2626',
          700: '#b91c1c',
          800: '#991b1b',
          900: '#7f1d1d',
          950: '#450a0a',
        },
        'stone':{
          50: '#fafaf9',
          100: '#f5f5f4',
          200: '#e7e5e4',
          300: '#d6d3d1',
          400: '#a8a29e',
          500: '#78716c',
          600: '#57534e',
          700: '#44403c',
          800: '#292524',
          DEFAULT: '#292524',
          900: '#1c1917',
          950: '#0c0a09',
        }
      },
      animation:{
        'infinite-scroll':'infinite-scroll 35s linear infinite',
      },
      keyframes:{
        'infinite-scroll':{
          from:{transform:'translateX(0)'},
          to:{transform:'translateX(-100%)'},
        }
      }
    },
  },

  plugins: [
    forms,
    // print-narrow: receipt paper that is too narrow for the table of the products:
    // 58 mm paper, or 80 mm paper with margins of 5 mm or more (for example the
    // default margins of the browser). A print area of 72 mm, as on most 80 mm
    // receipt printers, keeps the table.
    // print-receipt: all receipt paper, also 80 mm without margins.
    plugin(({ addVariant }) => {
      addVariant('print-narrow', '@media print and (max-width: 71mm)');
      addVariant('print-receipt', '@media print and (max-width: 81mm)');
    }),
  ],
});
