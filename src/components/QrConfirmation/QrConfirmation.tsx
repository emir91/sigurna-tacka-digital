import { useEffect } from 'react';

type QrConfirmationProps = {
  confirm: () => Promise<void>;
};

const QrConfirmation = ({ confirm }: QrConfirmationProps) => {
  useEffect(() => {
    void confirm();
  }, [confirm]);
  return null;
};

export default QrConfirmation;
