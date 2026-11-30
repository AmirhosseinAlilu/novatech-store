import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { FormField } from './FormField';
import { Input } from './Input';

describe('FormField', () => {
  it('renders the label and wires it to the input', () => {
    render(
      <FormField label="Email" htmlFor="email">
        <Input id="email" />
      </FormField>,
    );

    const input = screen.getByLabelText('Email');
    expect(input).toHaveAttribute('id', 'email');
  });

  it('renders the hint when there is no error', () => {
    render(
      <FormField label="Email" hint="example.com">
        <Input />
      </FormField>,
    );

    expect(screen.getByText('example.com')).toBeInTheDocument();
  });

  it('renders the error and hides the hint', () => {
    render(
      <FormField label="Email" hint="example.com" error="Email is required">
        <Input invalid />
      </FormField>,
    );

    expect(screen.getByRole('alert')).toHaveTextContent('Email is required');
    expect(screen.queryByText('example.com')).not.toBeInTheDocument();
  });

  it('marks the field as required', () => {
    render(
      <FormField label="Email" required>
        <Input />
      </FormField>,
    );

    expect(screen.getByText('*')).toBeInTheDocument();
  });
});
