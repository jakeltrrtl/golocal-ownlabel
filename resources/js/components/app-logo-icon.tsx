import type { SVGAttributes } from 'react';

/** A label on a bottle shoulder: the own-label mark. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 24 24"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden
        >
            <path
                d="M9.5 2.5h5v3.2c0 .9.5 1.7 1.3 2.2l.6.4c1.3.8 2.1 2.2 2.1 3.7V20a1.5 1.5 0 0 1-1.5 1.5h-10A1.5 1.5 0 0 1 5.5 20v-8c0-1.5.8-2.9 2.1-3.7l.6-.4c.8-.5 1.3-1.3 1.3-2.2V2.5Z"
                stroke="currentColor"
                strokeWidth="1.6"
                strokeLinejoin="round"
            />
            <rect x="5.5" y="12" width="13" height="5.5" fill="currentColor" />
        </svg>
    );
}
