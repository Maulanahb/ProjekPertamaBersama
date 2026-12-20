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
                display: ["Plus Jakarta Sans", "Jakarta Fallback", ...defaultTheme.fontFamily.sans],
            },

            colors: {
                // Brand
                primary: {
                    DEFAULT: "#1D4ED8", // Royal Sapphire
                    dark: "#1E40AF",
                    container: "#2563EB", // Cobalt (hover / focus)
                    soft: "#DBEAFE",
                },
                secondary: "#0284C7",
                accent: {
                    DEFAULT: "#06B6D4",
                    dark: "#0891B2",
                },
                tertiary: "#E0F2FE",
                ink: "#0F172A",
                muted: "#475569",
                canvas: "#F8FAFC",
                line: "#E2E8F0",

                // Latar gradient body (dipakai di layout: from-wash-from, dst.)
                wash: {
                    from: "#F8FAFC",
                    via: "#EFF6FF",
                    to: "#E0F2FE",
                },

                // Sidebar gelap
                sidebar: {
                    start: "#0F172A",
                    end: "#1E3A8A",
                },

                // Status semantik
                success: { bg: "#ECFDF5", border: "#A7F3D0", text: "#047857" },
                warning: { bg: "#FFFBEB", border: "#FDE68A", text: "#B45309" },
                danger: { bg: "#FEF2F2", border: "#FECACA", text: "#B91C1C" },
                info: { bg: "#EFF6FF", border: "#BFDBFE", text: "#1D4ED8" },
            },

            fontSize: {
                h1: ["32px", { lineHeight: "40px", letterSpacing: "-0.02em", fontWeight: "600" }],
                h2: ["22px", { lineHeight: "28px", letterSpacing: "-0.01em", fontWeight: "600" }],
                h3: ["18px", { lineHeight: "24px", letterSpacing: "-0.005em", fontWeight: "600" }],
                body: ["14px", { lineHeight: "20px" }],
                small: ["13px", { lineHeight: "18px" }],
                label: ["12px", { lineHeight: "16px", letterSpacing: "0.06em", fontWeight: "700" }],
            },

            borderRadius: {
                card: "16px",
                input: "8px",
                btn: "8px",
            },

            boxShadow: {
                card: "0px 4px 20px -2px rgba(37, 99, 235, 0.05), 0px 2px 6px -1px rgba(15, 23, 42, 0.04)",
                popover: "0px 12px 32px -4px rgba(37, 99, 235, 0.10), 0px 4px 12px -2px rgba(15, 23, 42, 0.06)",
                modal: "0px 24px 48px -8px rgba(15, 23, 42, 0.28)",
                glow: "0px 4px 14px rgba(29, 78, 216, 0.35)",
            },
        },
    },

    plugins: [forms],
};