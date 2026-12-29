import defaultTheme from "tailwindcss/defaultTheme";
import forms from "@tailwindcss/forms";

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        "./vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php",
        "./storage/framework/views/*.php",
        "./resources/views/**/*.blade.php",
        "./resources/js/**/*.{js,jsx,ts,tsx}",
        "./app/View/Components/**/*.php",
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ["Inter", "Inter Fallback", ...defaultTheme.fontFamily.sans],
                display: ["Inter", "Inter Fallback", ...defaultTheme.fontFamily.sans],
                mono: ["Inter", "Inter Fallback", ...defaultTheme.fontFamily.sans],
            },

            colors: {
                // Brand (PT. Manggala Areta Solusindo — Merah & Hijau)
                "mas-red": {
                    DEFAULT: "#B91C1C",
                    dark: "#881317",
                    soft: "#FEF2F2",
                },
                "mas-green": {
                    DEFAULT: "#15803D",
                    dark: "#14532D",
                    soft: "#DCFCE7",
                },
                primary: {
                    DEFAULT: "#93000B", // Merah Kirmizi
                    dark: "#881317",
                    container: "#B91C1C",
                    soft: "#FEF2F2",
                },
                secondary: {
                    DEFAULT: "#006D30", // Hijau Hutan
                    dark: "#14532D",
                    container: "#DCFCE7",
                    soft: "#DCFCE7",
                },
                accent: {
                    DEFAULT: "#B91C1C",
                    dark: "#881317",
                },
                tertiary: {
                    DEFAULT: "#5D5248",
                    container: "#EFECE7",
                    soft: "#F4F1EC",
                },
                ink: "#16201A",
                muted: "#46574D",
                canvas: "#F7FAF8",
                line: "#DCE5DF",
                outline: "#667A6E",
                "border-subtle": "#DCE5DF",
                "border-muted": "#EBF1ED",
                surface: {
                    bright: "#FFFFFF",
                    low: "#F0F5F2",
                    dim: "#E4ECE7",
                },

                // Latar gradient body (dipakai di layout: from-wash-from, dst.)
                wash: {
                    from: "#F7FAF8",
                    via: "#F0F5F2",
                    to: "#E4ECE7",
                },

                // Sidebar hijau hutan gelap
                sidebar: {
                    start: "#14532D",
                    end: "#14532D",
                    surface: "#14532D",
                    hover: "#166534",
                    active: "#B91C1C",
                    text: "#F2FBF5",
                    muted: "#A7C9B4",
                },

                // Status semantik
                success: { bg: "#DCFCE7", border: "#A7C9B4", text: "#14532D" },
                warning: { bg: "#FFFBEB", border: "#FDE68A", text: "#B45309" },
                danger: { bg: "#FEF2F2", border: "#FFDAD6", text: "#93000A" },
                info: { bg: "#F0F5F2", border: "#DCE5DF", text: "#14532D" },
            },

            fontSize: {
                "display-md": ["36px", { lineHeight: "44px", letterSpacing: "-0.5px", fontWeight: "700" }],
                "display-md-mobile": ["28px", { lineHeight: "36px", letterSpacing: "-0.25px", fontWeight: "700" }],
                "headline-lg": ["24px", { lineHeight: "32px", letterSpacing: "-0.3px", fontWeight: "700" }],
                "headline-md": ["20px", { lineHeight: "28px", letterSpacing: "-0.2px", fontWeight: "600" }],
                "title-md": ["16px", { lineHeight: "24px", letterSpacing: "-0.1px", fontWeight: "600" }],
                "title-sm": ["14px", { lineHeight: "20px", letterSpacing: "0px", fontWeight: "600" }],
                "body-md": ["14px", { lineHeight: "22px", letterSpacing: "0px", fontWeight: "400" }],
                "body-sm": ["12px", { lineHeight: "18px", letterSpacing: "0px", fontWeight: "400" }],
                "label-lg": ["13px", { lineHeight: "18px", letterSpacing: "0.1px", fontWeight: "600" }],
                "label-md": ["12px", { lineHeight: "16px", letterSpacing: "0.2px", fontWeight: "500" }],
                "label-sm": ["12px", { lineHeight: "14px", letterSpacing: "0.4px", fontWeight: "600" }],
                "mono-sm": ["12px", { lineHeight: "14px", letterSpacing: "0px", fontWeight: "500" }],
                h1: ["24px", { lineHeight: "32px", letterSpacing: "-0.3px", fontWeight: "700" }],
                h2: ["20px", { lineHeight: "28px", letterSpacing: "-0.2px", fontWeight: "600" }],
                h3: ["16px", { lineHeight: "24px", letterSpacing: "-0.1px", fontWeight: "600" }],
                body: ["14px", { lineHeight: "22px" }],
                small: ["12px", { lineHeight: "18px" }],
                label: ["13px", { lineHeight: "18px", letterSpacing: "0.1px", fontWeight: "600" }],
            },

            borderRadius: {
                card: "20px",
                input: "10px",
                btn: "10px",
            },

            boxShadow: {
                card: "0px 1px 3px 0px rgba(20, 29, 43, 0.04), 0px 1px 2px -1px rgba(20, 29, 43, 0.03)",
                popover: "0px 8px 24px -4px rgba(20, 29, 43, 0.08), 0px 2px 6px -1px rgba(20, 29, 43, 0.04)",
                modal: "0px 20px 40px -8px rgba(20, 29, 43, 0.20)",
                glow: "0px 4px 12px rgba(62, 104, 168, 0.20)",
            },
        },
    },

    plugins: [forms],
};