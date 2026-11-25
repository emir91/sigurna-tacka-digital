import type { Module } from '../types/module';

export const getModulePosition = (items: Module[], id: number) => {
  const index = items.findIndex((item) => item.id === id);
  return index < 0 ? null : { position: index + 1, total: items.length };
};
