import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import userEvent from '@testing-library/user-event';
import { Button, LinkButton } from './Button';

describe('Button', () => {
  it('renders its label', () => {
    render(<Button>Click here</Button>);
    expect(screen.getByRole('button', { name: 'Click here' })).toBeInTheDocument();
  });

  it('is clickable', async () => {
    const user = userEvent.setup();
    let clicked = false;
    render(<Button onClick={() => { clicked = true; }}>Click</Button>);

    await user.click(screen.getByRole('button'));
    expect(clicked).toBe(true);
  });

  it('is disabled when loading', () => {
    render(<Button loading>Loading</Button>);
    expect(screen.getByRole('button')).toBeDisabled();
  });

  it('is disabled when disabled', () => {
    render(<Button disabled>Disabled</Button>);
    expect(screen.getByRole('button')).toBeDisabled();
  });

  it('renders a link button as a link', () => {
    render(
      <MemoryRouter>
        <LinkButton to="/test">Link</LinkButton>
      </MemoryRouter>,
    );
    expect(screen.getByRole('link', { name: 'Link' })).toHaveAttribute('href', '/test');
  });
});
