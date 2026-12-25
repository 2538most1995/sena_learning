module.exports = {
  content: [
    './{index,start,quiz,lesson,result,certificate,certificate_view,shared_quiz,help,install}.php',
    './{admin,auth,includes}/*.php',
    './assets/{js,ts}/*.{js,ts}',
  ],
  theme: {
    extend: {
      fontFamily: { sans: ['Anuphan', '"Noto Sans Thai"', 'Inter', 'ui-sans-serif', 'system-ui'] },
      colors: {
        ink: '#102033',
        sea: '#0F766E',
        mint: '#10B981',
        sun: '#F59E0B',
      },
      boxShadow: { soft: '0 18px 60px rgba(16, 32, 51, 0.10)' },
    },
  },
};
