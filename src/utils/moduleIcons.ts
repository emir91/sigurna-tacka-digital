import bodyHeart from '../assets/icons/Body-Heart.svg';
import brain from '../assets/icons/Brain.svg';
import eye from '../assets/icons/Eye.svg';
import shield from '../assets/icons/Shield.svg';
import signpost from '../assets/icons/Signpost.svg';
import supportGroup from '../assets/icons/Support-Group.svg';

const icons: Record<string, string> = {
  eye,
  brain,
  shield,
  'body-heart': bodyHeart,
  signpost,
  'support-group': supportGroup,
};

export const getModuleIcon = (key: string): string =>
  Object.hasOwn(icons, key) ? icons[key] : eye;
