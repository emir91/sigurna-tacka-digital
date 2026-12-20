export type Module = {
  id: number;
  slug: string;
  title: string;
  description: string;
  moduleType?: 'educational' | 'support';
  videoUrl: string;
  videoSource: 'youtube' | 'media' | 'none';
  videoMimeType: string;
  workbook?: { url: string; filename: string } | null;
  iconKey: string;
  order: number;
};

export type ModuleListResponse = {
  items: Module[];
  total: number;
};
