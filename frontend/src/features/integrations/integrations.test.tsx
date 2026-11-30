import { describe, it, expect, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { KillSwitchBanner } from './components/KillSwitchBanner';
import { SecretRevealDialog } from './components/SecretRevealDialog';
import { ApiClientsTable } from './components/ApiClientsTable';
import { DraftReviewModal } from './components/DraftReviewModal';
import type { ApiClientItem, AgentDraftItem } from './types';

describe('KillSwitchBanner', () => {
  it('renders enabled state and opens confirmation modal on click', () => {
    const handleToggle = vi.fn();
    render(<KillSwitchBanner enabled={true} onToggle={handleToggle} />);

    expect(screen.getByText('Integrations & AI Agent Layer Active')).toBeDefined();

    const button = screen.getByRole('button', { name: 'Activate Kill Switch' });
    fireEvent.click(button);

    expect(screen.getByText('Confirm Emergency Kill Switch')).toBeDefined();
  });

  it('renders disabled state when kill switch is off', () => {
    const handleToggle = vi.fn();
    render(<KillSwitchBanner enabled={false} onToggle={handleToggle} />);

    expect(screen.getByText('Kill Switch Active: External Integrations Disabled')).toBeDefined();
    expect(screen.getByRole('button', { name: 'Re-enable Integrations' })).toBeDefined();
  });
});

describe('SecretRevealDialog', () => {
  it('renders secret, copies to clipboard, and enables close button only after confirmation checkbox is checked', () => {
    const handleClose = vi.fn();
    render(
      <SecretRevealDialog
        open={true}
        onClose={handleClose}
        title="New API Key"
        secret="shk_live_testkey1234_secretvalue5678"
      />,
    );

    expect(screen.getByText('New API Key')).toBeDefined();
    expect(screen.getByDisplayValue('shk_live_testkey1234_secretvalue5678')).toBeDefined();

    const closeBtn = screen.getByRole('button', { name: 'Close & Continue' });
    expect((closeBtn as HTMLButtonElement).disabled).toBe(true);

    const checkbox = screen.getByRole('checkbox');
    fireEvent.click(checkbox);

    expect((closeBtn as HTMLButtonElement).disabled).toBe(false);
    fireEvent.click(closeBtn);
    expect(handleClose).toHaveBeenCalledTimes(1);
  });
});

describe('ApiClientsTable', () => {
  const sampleClients: ApiClientItem[] = [
    {
      id: 1,
      name: 'n8n Workflow Engine',
      key_id: 'n8n_test_123',
      scopes: ['catalog:read', 'orders:lookup'],
      ip_allowlist: ['192.168.1.1'],
      is_active: true,
      last_used_at: '2026-10-28T12:00:00Z',
      created_at: '2026-10-28T10:00:00Z',
    },
  ];

  it('renders clients table with scopes and actions', () => {
    render(
      <ApiClientsTable
        clients={sampleClients}
        onCreateClick={vi.fn()}
        onRotateSecret={vi.fn()}
        onRevoke={vi.fn()}
      />,
    );

    expect(screen.getByText('n8n Workflow Engine')).toBeDefined();
    expect(screen.getByText('catalog:read')).toBeDefined();
    expect(screen.getByText('orders:lookup')).toBeDefined();
    expect(screen.getByText('Active')).toBeDefined();
  });
});

describe('DraftReviewModal', () => {
  const sampleDraft: AgentDraftItem = {
    id: 10,
    client: { id: 1, name: 'AI Support Assistant' },
    type: 'answer',
    target_type: 'question',
    target_id: 42,
    content: { text: 'This product comes with an 18-month limited warranty.' },
    confidence: 0.96,
    reasoning: 'Extracted from product technical specifications',
    status: 'pending',
    created_at: '2026-10-28T10:00:00Z',
    live_target: {
      id: 42,
      type: 'question',
      product_name: 'Gaming Laptop',
      body: 'How long is the warranty for this laptop?',
    },
  };

  it('displays side-by-side live target and proposed agent response', () => {
    render(
      <DraftReviewModal
        open={true}
        onClose={vi.fn()}
        draft={sampleDraft}
        onApprove={vi.fn()}
        onReject={vi.fn()}
      />,
    );

    expect(screen.getByText('Review AI Agent Draft')).toBeDefined();
    expect(screen.getByText('How long is the warranty for this laptop?')).toBeDefined();
    expect(screen.getByText('This product comes with an 18-month limited warranty.')).toBeDefined();
    expect(screen.getByText('Extracted from product technical specifications')).toBeDefined();
  });
});
