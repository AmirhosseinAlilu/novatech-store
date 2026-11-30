import React from 'react';
import type { ContentBlock } from '../../types';

interface BlockEditorProps {
  blocks: ContentBlock[];
  onChange: (blocks: ContentBlock[]) => void;
}

export const BlockEditor: React.FC<BlockEditorProps> = ({ blocks, onChange }) => {
  const updateBlock = (index: number, updated: ContentBlock) => {
    const copy = [...blocks];
    copy[index] = updated;
    onChange(copy);
  };

  const removeBlock = (index: number) => {
    onChange(blocks.filter((_, i) => i !== index));
  };

  const moveBlock = (index: number, direction: 'up' | 'down') => {
    const targetIndex = direction === 'up' ? index - 1 : index + 1;
    if (targetIndex < 0 || targetIndex >= blocks.length) return;
    const copy = [...blocks];
    const [moved] = copy.splice(index, 1);
    if (!moved) return;
    copy.splice(targetIndex, 0, moved);
    onChange(copy);
  };

  const addBlock = (type: ContentBlock['type']) => {
    let newBlock: ContentBlock;
    switch (type) {
      case 'heading':
        newBlock = {
          type: 'heading',
          level: 2,
          text: '',
          id: '',
        };
        break;
      case 'paragraph':
        newBlock = {
          type: 'paragraph',
          text: '',
        };
        break;
      case 'list':
        newBlock = {
          type: 'list',
          style: 'bullet',
          items: [''],
        };
        break;
      case 'image':
        newBlock = {
          type: 'image',
          url: '',
          alt: '',
          caption: '',
        };
        break;
      case 'quote':
        newBlock = {
          type: 'quote',
          text: '',
          author: '',
        };
        break;
    }
    onChange([...blocks, newBlock]);
  };

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h3 className="text-sm font-bold text-neutral-800">Content Blocks ({blocks.length} blocks)</h3>
        <span className="text-2xs text-neutral-500">Maximum 150 structured text blocks</span>
      </div>

      {blocks.length === 0 ? (
        <div className="p-8 text-center border-2 border-dashed border-neutral-200 rounded-2xl bg-neutral-50/50">
          <p className="text-sm text-neutral-600 mb-3">No content blocks have been added yet.</p>
          <p className="text-xs text-neutral-500">Use the buttons below to add your first paragraph, heading, or image.</p>
        </div>
      ) : (
        <div className="space-y-3">
          {blocks.map((block, index) => (
            <div
              key={index}
              className="bg-white rounded-xl border border-neutral-200/90 p-4 shadow-2xs transition-shadow hover:shadow-xs"
            >
              <div className="flex items-center justify-between mb-3 pb-2 border-b border-neutral-100 text-xs text-neutral-500">
                <div className="flex items-center gap-2">
                  <span className="font-mono bg-neutral-100 text-neutral-700 px-2 py-0.5 rounded text-2xs">
                    #{index + 1}
                  </span>
                  <span className="font-semibold text-neutral-800">
                    {block.type === 'heading' && `Heading (H${block.level})`}
                    {block.type === 'paragraph' && 'Text Paragraph'}
                    {block.type === 'list' && (block.style === 'ordered' ? 'Ordered List' : 'Bullet List')}
                    {block.type === 'image' && 'Content Image'}
                    {block.type === 'quote' && 'Quote'}
                  </span>
                </div>

                <div className="flex items-center gap-1">
                  <button
                    type="button"
                    onClick={() => moveBlock(index, 'up')}
                    disabled={index === 0}
                    aria-label="Move up"
                    className="p-1 rounded text-neutral-500 hover:text-neutral-900 hover:bg-neutral-100 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer"
                  >
                    <svg className="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 15l7-7 7 7" />
                    </svg>
                  </button>
                  <button
                    type="button"
                    onClick={() => moveBlock(index, 'down')}
                    disabled={index === blocks.length - 1}
                    aria-label="Move down"
                    className="p-1 rounded text-neutral-500 hover:text-neutral-900 hover:bg-neutral-100 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer"
                  >
                    <svg className="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 9l-7 7-7-7" />
                    </svg>
                  </button>
                  <button
                    type="button"
                    onClick={() => removeBlock(index)}
                    aria-label="Remove block"
                    className="p-1 rounded text-rose-500 hover:text-rose-700 hover:bg-rose-50 cursor-pointer ms-1"
                  >
                    <svg className="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    </svg>
                  </button>
                </div>
              </div>

              {/* Block Editor Content */}
              {block.type === 'heading' && (
                <div className="space-y-2">
                  <div className="flex gap-2">
                    <select
                      value={block.level}
                      onChange={(e) =>
                        updateBlock(index, {
                          ...block,
                          level: Number(e.target.value) as 2 | 3,
                        })
                      }
                      className="rounded-lg border border-neutral-300 px-3 py-1.5 text-xs bg-white text-neutral-800 focus:border-brand-500 focus:outline-hidden"
                    >
                      <option value={2}>H2 (Main Section Heading)</option>
                      <option value={3}>H3 (Subheading)</option>
                    </select>
                    <input
                      type="text"
                      placeholder="Heading text..."
                      value={block.text}
                      onChange={(e) =>
                        updateBlock(index, {
                          ...block,
                          text: e.target.value,
                        })
                      }
                      className="flex-1 rounded-lg border border-neutral-300 px-3 py-1.5 text-xs focus:border-brand-500 focus:outline-hidden"
                    />
                  </div>
                </div>
              )}

              {block.type === 'paragraph' && (
                <textarea
                  rows={4}
                  placeholder="Write paragraph text here..."
                  value={block.text}
                  onChange={(e) =>
                    updateBlock(index, {
                      ...block,
                      text: e.target.value,
                    })
                  }
                  className="w-full rounded-lg border border-neutral-300 p-2.5 text-xs leading-relaxed focus:border-brand-500 focus:outline-hidden"
                />
              )}

              {block.type === 'list' && (
                <div className="space-y-2">
                  <div className="flex items-center gap-2 mb-2">
                    <label className="text-xs text-neutral-600 flex items-center gap-1.5 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={block.style === 'ordered'}
                        onChange={(e) =>
                          updateBlock(index, {
                            ...block,
                            style: e.target.checked ? 'ordered' : 'bullet',
                          })
                        }
                        className="rounded border-neutral-300 text-brand-600 focus:ring-brand-500"
                      />
                      <span>Numbered list (ordered)</span>
                    </label>
                  </div>
                  {block.items.map((item, itemIdx) => (
                    <div key={itemIdx} className="flex gap-2 items-center">
                      <span className="text-neutral-400 text-xs w-4 text-center">
                        {block.style === 'ordered' ? `${itemIdx + 1}.` : '•'}
                      </span>
                      <input
                        type="text"
                        value={item}
                        placeholder={`Item ${itemIdx + 1}...`}
                        onChange={(e) => {
                          const newItems = [...block.items];
                          newItems[itemIdx] = e.target.value;
                          updateBlock(index, { ...block, items: newItems });
                        }}
                        className="flex-1 rounded-lg border border-neutral-300 px-3 py-1.5 text-xs focus:border-brand-500 focus:outline-hidden"
                      />
                      <button
                        type="button"
                        onClick={() => {
                          const newItems = block.items.filter((_, i) => i !== itemIdx);
                          updateBlock(index, { ...block, items: newItems });
                        }}
                        disabled={block.items.length <= 1}
                        className="text-neutral-400 hover:text-rose-600 disabled:opacity-20 cursor-pointer p-1"
                        aria-label="Remove item"
                      >
                        <svg className="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
                        </svg>
                      </button>
                    </div>
                  ))}
                  <button
                    type="button"
                    onClick={() => {
                      updateBlock(index, {
                        ...block,
                        items: [...block.items, ''],
                      });
                    }}
                    className="text-xs text-brand-600 hover:text-brand-700 font-medium flex items-center gap-1 mt-1 cursor-pointer"
                  >
                    <span>+ Add new list item</span>
                  </button>
                </div>
              )}

              {block.type === 'image' && (
                <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                  <div className="md:col-span-2">
                    <label className="block text-neutral-600 mb-1">Image URL</label>
                    <input
                      type="url"
                      dir="ltr"
                      placeholder="https://..."
                      value={block.url}
                      onChange={(e) => updateBlock(index, { ...block, url: e.target.value })}
                      className="w-full rounded-lg border border-neutral-300 px-3 py-1.5 focus:border-brand-500 focus:outline-hidden"
                    />
                  </div>
                  <div>
                    <label className="block text-neutral-600 mb-1">Alt Text (required for SEO)</label>
                    <input
                      type="text"
                      placeholder="Short image description..."
                      value={block.alt}
                      onChange={(e) => updateBlock(index, { ...block, alt: e.target.value })}
                      className="w-full rounded-lg border border-neutral-300 px-3 py-1.5 focus:border-brand-500 focus:outline-hidden"
                    />
                  </div>
                  <div>
                    <label className="block text-neutral-600 mb-1">Caption (Optional)</label>
                    <input
                      type="text"
                      placeholder="Caption below image..."
                      value={block.caption || ''}
                      onChange={(e) => updateBlock(index, { ...block, caption: e.target.value })}
                      className="w-full rounded-lg border border-neutral-300 px-3 py-1.5 focus:border-brand-500 focus:outline-hidden"
                    />
                  </div>
                </div>
              )}

              {block.type === 'quote' && (
                <div className="space-y-2 text-xs">
                  <div>
                    <label className="block text-neutral-600 mb-1">Quote text</label>
                    <textarea
                      rows={2}
                      placeholder="Quoted text..."
                      value={block.text}
                      onChange={(e) => updateBlock(index, { ...block, text: e.target.value })}
                      className="w-full rounded-lg border border-neutral-300 p-2 focus:border-brand-500 focus:outline-hidden"
                    />
                  </div>
                  <div>
                    <label className="block text-neutral-600 mb-1">Author / Source (Optional)</label>
                    <input
                      type="text"
                      placeholder="Author or source name..."
                      value={block.author || ''}
                      onChange={(e) => updateBlock(index, { ...block, author: e.target.value })}
                      className="w-full rounded-lg border border-neutral-300 px-3 py-1.5 focus:border-brand-500 focus:outline-hidden"
                    />
                  </div>
                </div>
              )}
            </div>
          ))}
        </div>
      )}

      {/* Add Block Bar */}
      <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-neutral-200">
        <span className="text-xs text-neutral-500 font-medium me-1">Add block:</span>
        <button
          type="button"
          onClick={() => addBlock('paragraph')}
          className="px-3 py-1.5 rounded-lg border border-neutral-300 bg-white text-xs text-neutral-700 hover:bg-neutral-50 hover:border-neutral-400 cursor-pointer transition-colors shadow-2xs"
        >
          + Paragraph
        </button>
        <button
          type="button"
          onClick={() => addBlock('heading')}
          className="px-3 py-1.5 rounded-lg border border-neutral-300 bg-white text-xs text-neutral-700 hover:bg-neutral-50 hover:border-neutral-400 cursor-pointer transition-colors shadow-2xs"
        >
          + Heading
        </button>
        <button
          type="button"
          onClick={() => addBlock('list')}
          className="px-3 py-1.5 rounded-lg border border-neutral-300 bg-white text-xs text-neutral-700 hover:bg-neutral-50 hover:border-neutral-400 cursor-pointer transition-colors shadow-2xs"
        >
          + List
        </button>
        <button
          type="button"
          onClick={() => addBlock('image')}
          className="px-3 py-1.5 rounded-lg border border-neutral-300 bg-white text-xs text-neutral-700 hover:bg-neutral-50 hover:border-neutral-400 cursor-pointer transition-colors shadow-2xs"
        >
          + Image
        </button>
        <button
          type="button"
          onClick={() => addBlock('quote')}
          className="px-3 py-1.5 rounded-lg border border-neutral-300 bg-white text-xs text-neutral-700 hover:bg-neutral-50 hover:border-neutral-400 cursor-pointer transition-colors shadow-2xs"
        >
          + Quote
        </button>
      </div>
    </div>
  );
};
