import { SVGAttributes } from 'react';

/** Marca do Alinhavo: um "A" atravessado por um alinhavo (o mesmo desenho do favicon). */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg">
            <rect width="64" height="64" rx="14" fill="#1C1B19" />
            <path d="M18 51 32 14l14 37" fill="none" stroke="#C6A15B" strokeWidth="6.5" strokeLinecap="round" strokeLinejoin="round" />
            <path d="M11 39h42" fill="none" stroke="#F3EAD7" strokeWidth="4" strokeLinecap="round" strokeDasharray="5 12.5 7 12.5 5" />
        </svg>
    );
}
