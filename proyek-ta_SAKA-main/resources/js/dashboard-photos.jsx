import React from 'react';
import { createRoot } from 'react-dom/client';
import GradualBlur from './components/GradualBlur.jsx';

for (const cover of document.querySelectorAll('[data-dashboard-cover-blur]')) {
    createRoot(cover).render(
        <GradualBlur
            position="bottom"
            height="2.5rem"
            strength={0.8}
            layers={4}
            curve="bezier"
            tint="rgba(219, 239, 252, 0.45)"
            zIndex={0}
        />
    );
}
