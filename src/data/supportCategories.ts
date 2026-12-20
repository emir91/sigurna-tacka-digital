import bodyHeartIcon from '../assets/icons/Body-Heart.svg';
import homeHeartIcon from '../assets/icons/HomeHeart.svg';
import medicalBagIcon from '../assets/icons/MedicalBag.svg';
import scalesIcon from '../assets/icons/Scales.svg';
import shieldIcon from '../assets/icons/Shield.svg';
import supportGroupIcon from '../assets/icons/Support-Group.svg';
import type { SupportCategory } from '../types/support';

export const supportCategories: SupportCategory[] = [
  {
    id: 'centar-za-socijalni-rad',
    slug: 'centar-za-socijalni-rad',
    title: 'Centar za socijalni rad',
    iconSrc: supportGroupIcon,
    body: 'Socijalna zaštita, zaštita porodice i djece te usmjeravanje prema dostupnim uslugama.',
    link: {
      label: 'Kantonalni centar za socijalni rad – službe po općinama',
      url: 'https://kcsr.ba/sluzbe-socijalne-zastite-opcina',
    },
  },
  {
    id: 'centar-za-mentalno-zdravlje',
    slug: 'centar-za-mentalno-zdravlje',
    title: 'Centar za mentalno zdravlje',
    detailTitle: 'Centri za mentalno zdravlje',
    iconSrc: bodyHeartIcon,
    body: 'Psihološka, psihijatrijska i psihosocijalna podrška.',
    link: {
      label: 'Kontakti centara za mentalno zdravlje u KS',
      url: 'https://udruzenjemenssana.org/info-centar-menssana/kontakt-podaci-nadleznih-sluzbi-za-mentalno-zdravlje-u-kantonu-sarajevo/centri-za-mentalno-zdravlje/',
    },
  },
  {
    id: 'policija',
    slug: 'policija',
    title: 'Policija',
    iconSrc: shieldIcon,
    body: 'Prijava nasilja, prijetnji i neposredne ugroženosti.',
    link: {
      label: 'MUP Kantona Sarajevo – kontakti policijskih stanica',
      url: 'https://mup.ks.gov.ba/?qt-kontakti=1&quicktabs_2=0',
    },
    phones: [{ label: 'Hitni broj', number: '122' }],
  },
  {
    id: 'hitna-pomoc',
    slug: 'hitna-pomoc',
    title: 'Hitna pomoć',
    detailTitle: 'Hitna medicinska pomoć',
    iconSrc: medicalBagIcon,
    body: 'Hitno zdravstveno zbrinjavanje u slučaju povreda ili ugroženosti zdravlja.',
    link: {
      label: 'Zavod za hitnu medicinsku pomoć KS',
      url: 'https://hitnaks.ba/kontakti/',
    },
    phones: [{ label: 'Hitni broj', number: '124' }],
  },
  {
    id: 'pravna-pomoc',
    slug: 'pravna-pomoc',
    title: 'Pravna pomoć',
    detailTitle: 'Besplatna pravna pomoć',
    iconSrc: scalesIcon,
    body: 'Informisanje o pravima i mogućnostima ostvarivanja pravne zaštite.',
    link: {
      label: 'Kantonalni zavod za pružanje besplatne pravne pomoći',
      url: 'https://zbpp.ks.gov.ba/kontakti',
    },
  },
  {
    id: 'sigurne-kuce-specijalizirane-organizacije',
    slug: 'sigurne-kuce',
    title: 'Sigurne kuće / specijalizirane organizacije',
    detailTitle: 'Sigurne kuće i specijalizirane organizacije',
    iconSrc: homeHeartIcon,
    body: 'Specijalizirana podrška osobama koje doživljavaju nasilje i mogućnost zbrinjavanja u sigurnu kuću.',
    link: {
      label: 'Fondacija lokalne demokratije – SOS i podrška',
      url: 'https://fld.ba/bs/servisi/sos',
    },
    phones: [
      { label: 'SOS telefon KS', number: '033 222 000' },
      { label: 'SOS telefon FBiH', number: '1265' },
    ],
  },
];