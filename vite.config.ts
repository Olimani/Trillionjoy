import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

// `npm run build`         → production build for trillionjoy.ng (path routes: /collections/silver …)
// `npm run build:preview` → portable build with relative asset paths and #hash routes,
//                            for previewing the site where server rewrites are unavailable.
export default defineConfig(({ mode }) => ({
  base: mode === 'preview' ? './' : '/',
  plugins: [
    react(),
    tailwindcss(),
    {
      name: 'preview-html',
      transformIndexHtml(html) {
        if (mode !== 'preview') return html
        // relative favicon paths + page summary for the hosted preview
        return html
          .replace(/href="\/(favicon|apple-touch-icon)\.png"/g, 'href="./$1.png"')
          .replace(
            '</title>',
            '</title>\n    <meta name="claude:search" content="A luxury e-commerce website for Trillion Joy hampers with Silver, Gold and Diamond collections. Visitors browse each hamper\'s full contents, compare the tiers and send an order enquiry through WhatsApp. Forest green, cream and gold editorial design with large product photography, like a luxury department store gifting site." />',
          )
      },
    },
  ],
  build: {
    outDir: mode === 'preview' ? 'dist-preview' : 'dist',
    assetsInlineLimit: 0,
    cssCodeSplit: false,
  },
}))
