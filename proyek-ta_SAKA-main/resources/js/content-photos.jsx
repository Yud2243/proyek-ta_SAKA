import React from 'react';
import { createRoot } from 'react-dom/client';
import AnimatedContent from './components/AnimatedContent.jsx';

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
