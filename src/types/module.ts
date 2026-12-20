export type Module = {
  id: number;
  slug: string;
  title: string;
  description: string;
  videoUrl: string;
  videoSource: 'youtube' | 'media' | 'none';
  videoMimeType: string;
  iconKey: string;
  order: number;
};

export type ModuleListResponse = {
  items: Module[];
  total: number;
};
