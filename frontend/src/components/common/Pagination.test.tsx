import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { Pagination } from './Pagination';

describe('Pagination', () => {
  it('renders page links', () => {
    render(
      <MemoryRouter>
        <Pagination currentPage={2} lastPage={5} />
      </MemoryRouter>,
    );

    expect(screen.getByRole('link', { name: '1' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: '2' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: '5' })).toBeInTheDocument();
  });

  it('marks the current page', () => {
    render(
      <MemoryRouter>
        <Pagination currentPage={3} lastPage={5} />
      </MemoryRouter>,
    );

    expect(screen.getByRole('link', { name: '3' })).toHaveAttribute('aria-current', 'page');
  });

  it('hides when there is only one page', () => {
    const { container } = render(
      <MemoryRouter>
        <Pagination currentPage={1} lastPage={1} />
      </MemoryRouter>,
    );

    expect(container).toBeEmptyDOMElement();
  });

  it('links carry the page param', () => {
    render(
      <MemoryRouter>
        <Pagination currentPage={2} lastPage={5} />
      </MemoryRouter>,
    );

    expect(screen.getByRole('link', { name: '3' })).toHaveAttribute('href', '/?page=3');
  });
});
