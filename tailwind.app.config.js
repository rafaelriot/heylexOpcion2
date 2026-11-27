/** @type {import('tailwindcss').Config} */
module.exports = {
  darkMode: "class",
  content: [
    "./admin.html",
    "./admin.js",
    "./caseta.html",
    "./caseta.js",
    "./ui-dialogs.js"
  ],
  safelist: [
    "max-w-md",
    "max-w-lg",
    "max-w-xl",
    "max-w-2xl",
    "opacity-40",
    "opacity-45",
    "opacity-60",
    "opacity-70",
    "pointer-events-none",
    "cursor-not-allowed",
    "scale-95",
    "scale-100",
    "opacity-0",
    "hidden",
    "flex",
    "inline-flex",
    "pr-8"
  ],
  theme: {
    extend: {
      colors: {
        primary: "#002546",
        "primary-container": "#0d3b66",
        secondary: "#576500",
        "secondary-fixed": "#d4f034",
        "secondary-fixed-dim": "#b9d307",
        "surface": "#f8f9fc",
        "surface-container-low": "#f2f4f7",
        "surface-container": "#eceef1",
        "surface-container-high": "#e6e8eb",
        "surface-container-lowest": "#ffffff",
        "error": "#ba1a1a",
        "error-container": "#ffdad6",
        brand: {
          navy: "#001c38",
          blue: "#002546",
          accent: "#d4f034",
          dark: "#030914",
          card: "#0b1626",
          panel: "#0b1626",
          cardHover: "#112038",
          border: "#192c47",
          glow: "#10b981",
          denied: "#ef4444"
        }
      },
      fontFamily: {
        sans: ["Montserrat", "sans-serif"],
        mono: ["JetBrains Mono", "monospace"]
      }
    }
  }
};
