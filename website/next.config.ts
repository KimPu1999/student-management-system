import type { NextConfig } from 'next';

const nextConfig: NextConfig = {
  // Keep the hot-reload server's manifest separate from production builds.
  // Sharing `.next` lets `next build` overwrite chunks used by `next dev`,
  // which causes intermittent "Cannot find module './<chunk>.js'" 500s.
  distDir: process.env.NODE_ENV === 'development' ? '.next-dev' : '.next',
  outputFileTracingRoot: process.cwd(),
};

export default nextConfig;
