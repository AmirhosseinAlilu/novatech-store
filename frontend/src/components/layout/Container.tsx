import { type ReactNode } from 'react';
import { cn } from '@/lib/cn';

/**
 * The content column.
 *
 * One centered max-width container with consistent gutters, so every page
 * insets its content the same way and nothing has to think about margins.
 * `size` picks the width — a form gets a narrower column than a product grid.
 */

export interface ContainerProps {
  children: ReactNode;
  size?: 'sm' | 'md' | 'lg' | 'xl' | 'full';
  className?: string;
  as?: 'div' | 'main' | 'section' | 'article' | 'nav' | 'aside';
}

const sizes = {
  sm: 'max-w-2xl',
  md: 'max-w-4xl',
  lg: 'max-w-6xl',
  xl: 'max-w-7xl',
  full: 'max-w-full',
};

export function Container({ children, size = 'xl', className, as: Component = 'div' }: ContainerProps) {
  return (
    <Component className={cn('mx-auto w-full px-4 sm:px-6 lg:px-8', sizes[size], className)}>
      {children}
    </Component>
  );
}
