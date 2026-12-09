import { SVGAttributes } from 'react';

export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" fill="none" aria-hidden="true">
            {[0, 72, 144, 216, 288].map((angle) => (
                <path
                    key={angle}
                    d="M32 25C23 20 23 10 32 4C41 10 41 20 32 25Z"
                    transform={`rotate(${angle} 32 32)`}
                    fill="currentColor"
                />
            ))}
            <circle cx="32" cy="32" r="4" fill="#B39155" />
        </svg>
    );
}
