// Lighthouse CI config — point at a local dev server with `npm run dev` running.
// Override URLs per project: set LHCI_URL env var or edit `collect.url`.
//
// Usage:
//   npx lhci autorun --config=lighthouserc.cjs
//
// Thresholds are warn-not-error by default so a new project doesn't fail
// before content is in. Flip to "error" once you've baselined.
module.exports = {
  ci: {
    collect: {
      url: process.env.LHCI_URL ? process.env.LHCI_URL.split(',') : ['http://localhost:10003/'],
      numberOfRuns: 1,
      settings: {
        preset: 'desktop',
        chromeFlags: '--no-sandbox --headless=new',
      },
    },
    assert: {
      assertions: {
        'categories:performance': ['warn', { minScore: 0.85 }],
        'categories:accessibility': ['warn', { minScore: 0.9 }],
        'categories:best-practices': ['warn', { minScore: 0.9 }],
        'categories:seo': ['warn', { minScore: 0.9 }],
        'cumulative-layout-shift': ['warn', { maxNumericValue: 0.1 }],
        'total-blocking-time': ['warn', { maxNumericValue: 300 }],
      },
    },
    upload: {
      target: 'temporary-public-storage',
    },
  },
};
