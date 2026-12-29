import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import typography from '@tailwindcss/typography';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
        './app/Models/Course.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['"Be Vietnam Pro"', ...defaultTheme.fontFamily.sans],
                // Chữ viết tay, chỉ dùng trên nhãn vở
                hand: ['"Playpen Sans"', '"Be Vietnam Pro"', 'cursive'],
            },
            // Màu theo logo VLUTE: xanh dương đậm (chữ ĐH CN) và xanh lá (nền logo)
            colors: {
                brand: {
                    50: '#eef1fb', 100: '#dbe1f6', 200: '#b7c2ec', 300: '#8c9bdd', 400: '#5f71cc',
                    500: '#3d50b8', 600: '#2e3d9c', 700: '#263280', 800: '#1f2868', 900: '#181f50',
                },
                accent: {
                    50: '#ecfaf0', 100: '#d0f2da', 200: '#a3e4b6', 300: '#6fd18c', 400: '#45bd67',
                    500: '#2ea84f', 600: '#228a40', 700: '#1c6e35',
                },
                // Bút dạ quang, chỉ dùng cho phần trích từ tài liệu
                marker: { DEFAULT: '#ffe873', soft: '#fff6c7', ink: '#6b5600' },
                paper: '#f6f8fc',
            },
        },
    },

    plugins: [forms, typography],
};
