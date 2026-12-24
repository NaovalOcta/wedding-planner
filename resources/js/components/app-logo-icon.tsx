import { cn } from '@/lib/utils';
import { cva, type VariantProps } from 'class-variance-authority';
import type { SVGAttributes } from 'react';

const logoVariants = cva(
  'w-auto h-auto',
  {
    variants: {
      size: {
        sm: 'min-w-22',
        md: 'min-w-22 sm:min-w-40',
      },
    },
    defaultVariants: {
      size: 'md',
    },
  }
);

type LogoIconProps = SVGAttributes<SVGElement> &
  VariantProps<typeof logoVariants>;

export default function AppLogoIcon({
  size,
  className,
  ...props
}: LogoIconProps) {
  return (
    <svg
      {...props}
      viewBox="0 0 1000 700"
      xmlns="http://www.w3.org/2000/svg"
      className={cn(logoVariants({ size }), className)}
      preserveAspectRatio="xMidYMid meet"
    >
      {/* =================================
          DEFINITIONS
          ================================= */}
      <defs>
        {/* Gold gradient */}
        <linearGradient
          id="goldGradient"
          x1="0%"
          y1="0%"
          x2="100%"
          y2="100%"
        >
          <stop offset="0%" stopColor="#a8357c" />
          <stop offset="100%" stopColor="#a8357c" />
        </linearGradient>

        {/* Coral gradient */}
        <linearGradient
          id="coralGradient"
          x1="0%"
          y1="0%"
          x2="100%"
          y2="100%"
        >
          <stop offset="0%" stopColor="#F27B7B" />
          <stop offset="100%" stopColor="#EE6868" />
        </linearGradient>
      </defs>

      {/* =================================
          HEART
          ================================= */}
      <path
        d="
          M 500 105
          C 488 88, 458 86, 452 110
          C 448 128, 470 143, 500 160
          C 530 143, 552 128, 548 110
          C 542 86, 512 88, 500 105
          Z
        "
        fill="#EE6868"
      />

      {/* =================================
          SMALL HEART SPARK
          ================================= */}
      <circle
        cx="500"
        cy="76"
        r="7"
        fill="#EE6868"
      />

      {/* =================================
          WEDDING RINGS
          ================================= */}

      {/* Left Ring */}
      <circle
        cx="425"
        cy="285"
        r="135"
        fill="none"
        stroke="url(#goldGradient)"
        strokeWidth="30"
      />

      {/* Right Ring */}
      <circle
        cx="575"
        cy="285"
        r="135"
        fill="none"
        stroke="url(#coralGradient)"
        strokeWidth="30"
      />

      {/* =================================
          INTERLOCKING EFFECT
          ================================= */}

      {/* Gold crossing section */}
      <path
        d="
          M 530 185
          C 500 210, 485 245, 485 285
          C 485 325, 500 360, 530 385
        "
        fill="none"
        stroke="#FFFFFF"
        strokeWidth="34"
      />

      <path
        d="
          M 530 185
          C 505 210, 492 245, 492 285
          C 492 325, 505 360, 530 385
        "
        fill="none"
        stroke="url(#goldGradient)"
        strokeWidth="30"
      />

      {/* Coral crossing section */}
      <path
        d="
          M 470 185
          C 495 210, 508 245, 508 285
          C 508 325, 495 360, 470 385
        "
        fill="none"
        stroke="#FFFFFF"
        strokeWidth="34"
      />

      <path
        d="
          M 470 185
          C 495 210, 508 245, 508 285
          C 508 325, 495 360, 470 385
        "
        fill="none"
        stroke="url(#coralGradient)"
        strokeWidth="30"
      />

      {/* =================================
          RIBBON / FLOWING RING TAIL
          ================================= */}

      {/* Gold flowing tail */}
      <path
        d="
          M 300 350
          C 325 405, 390 435, 455 425
          C 475 422, 495 415, 512 405
          C 480 445, 425 475, 365 465
          C 330 459, 300 440, 278 415
          C 292 410, 305 395, 300 350
          Z
        "
        fill="url(#goldGradient)"
      />

      {/* Coral flowing tail */}
      <path
        d="
          M 700 350
          C 675 405, 610 435, 545 425
          C 525 422, 505 415, 488 405
          C 520 445, 575 475, 635 465
          C 670 459, 700 440, 722 415
          C 708 410, 695 395, 700 350
          Z
        "
        fill="url(#coralGradient)"
      />

      {/* =================================
          SMALL DECORATIVE CURVES
          ================================= */}

      <path
        d="
          M 335 375
          C 355 405, 385 420, 420 420
        "
        fill="none"
        stroke="#FFBD52"
        strokeWidth="8"
        strokeLinecap="round"
      />

      <path
        d="
          M 665 375
          C 645 405, 615 420, 580 420
        "
        fill="none"
        stroke="#EE6868"
        strokeWidth="8"
        strokeLinecap="round"
      />

      {/* =================================
          LOGO NAME
          ================================= */}

      {size == "md" && (
        <>
          <text
            x="500"
            y="590"
            textAnchor="middle"
            fontFamily="'Playfair Display', Georgia, 'Times New Roman', serif"
            fontSize="110"
            fontWeight="600"
            fill="#4D315B"
            letterSpacing="1"
          >
            Eternal Vows
          </text>

          {/* =================================
            LOGO SUBTITLE
            ================================= */}

          <text
            x="500"
            y="670"
            textAnchor="middle"
            fontFamily="Arial, Helvetica, sans-serif"
            fontSize="60"
            fontWeight="500"
            fill="#8F719B"
            letterSpacing="8"
          >
            WEDDING PLANNER
          </text>
        </>)
      }
    </svg>
  );
}
