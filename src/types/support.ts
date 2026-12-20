export type SupportCategory = {
  id: string;
  slug: string;
  title: string;
  detailTitle?: string;
  iconSrc: string;
  body: string;
  link: { label: string; url: string };
  phones?: { label: string; number: string }[];
};