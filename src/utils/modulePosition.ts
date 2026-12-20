import type { Module } from '../types/module';

export const getModulePosition = (items: Module[], id: number) => {
  const educational = items.filter((item) => item.moduleType !== 'support');
  const index = educational.findIndex((item) => item.id === id);
  return index < 0 ? null : { position: index + 1, total: educational.length };
};
