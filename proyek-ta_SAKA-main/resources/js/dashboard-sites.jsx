import React from 'react';
import { createRoot } from 'react-dom/client';
import GradualBlur from './components/GradualBlur.jsx';

const track = document.querySelector('[data-site-track]');
const blur = document.querySelector('[data-site-track-blur]');

if (track && blur) {
    createRoot(blur).render(
        ['left', 'right'].map((position) => (
            <GradualBlur
                key={position}
                position={position}
                width="clamp(2.5rem, 8%, 4.5rem)"
                strength={2}
                layers={8}
                tint="rgba(236, 246, 253, 0.9)"
                container={track}
                autoHide
            />
        ))
    );
}
