import React from 'react';
import { createRoot } from 'react-dom/client';
import AnimatedContent from './components/AnimatedContent.jsx';
import GradualBlur from './components/GradualBlur.jsx';

for (const frame of document.querySelectorAll('[data-animated-content-photo]')) {
    const image = frame.querySelector('img');
    createRoot(frame).render(
        <AnimatedContent
            className="ui-content-photo-motion"
            distance={24}
            scale={0.96}
            initialOpacity={0.25}
            duration={0.65}
            threshold={0.05}
            style={{ visibility: 'visible' }}
        >
            <img src={image.src} alt={image.alt} loading={image.loading} decoding={image.decoding} />
        </AnimatedContent>
    );
}

const catalogBlur = document.querySelector('[data-catalog-scroll-blur]');

if (catalogBlur) {
    createRoot(catalogBlur).render(
        <GradualBlur
            position="bottom"
            height="min(6rem, 14svh)"
            strength={2}
            layers={8}
            curve="linear"
            exponential
            tint="rgba(241, 248, 253, 0.78)"
            container={window}
            autoHide
        />
    );
}
