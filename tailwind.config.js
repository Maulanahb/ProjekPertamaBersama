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
                // Brand (PT MAS Supply — Calm Analytics)
                primary: {
                    DEFAULT: "#3E68A8", // Slate Blue
                    dark: "#24457A",
                    container: "#E4EDF9",
                    soft: "#E4EDF9",
                },
                secondary: {
                    DEFAULT: "#276C55", // Sage Green
                    soft: "#E8F6F0",
                },
                accent: {
                    DEFAULT: "#3E68A8",
                    dark: "#24457A",
                },
                tertiary: {
                    DEFAULT: "#7C6A58",
                    soft: "#F3EFEA",
                },
                ink: "#182230",
                muted: "#526074",
                canvas: "#F5F7FA",
                line: "#E1E7F0",
                outline: "#6B7B8F",
                surface: {
                    bright: "#FFFFFF",
                    low: "#F0F4F9",
                    dim: "#E5EAF1",
                },

                // Latar gradient body (dipakai di layout: from-wash-from, dst.)
                wash: {
                    from: "#F5F7FA",
                    via: "#F0F4F9",
                    to: "#E5EAF1",
                },

                // Sidebar gelap
                sidebar: {
                    start: "#141D2B",
                    end: "#335A94",
                    surface: "#141D2B",
                    hover: "#1F2B3D",
                    active: "#335A94",
                    text: "#EEF2F7",
                    muted: "#9AA8BC",
                },

                // Status semantik
                success: { bg: "#E8F6F0", border: "#B8E2D0", text: "#1C5442" },
                warning: { bg: "#FFFBEB", border: "#FDE68A", text: "#B45309" },
                danger: { bg: "#F9EAEA", border: "#F4D6D6", text: "#A64446" },
                info: { bg: "#E4EDF9", border: "#C7DAF4", text: "#24457A" },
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