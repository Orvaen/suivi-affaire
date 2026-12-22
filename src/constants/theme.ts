/**
 * Below are the colors that are used in the app. The colors are defined in the light and dark mode.
 * There are many other ways to style your app. For example, [Nativewind](https://www.nativewind.dev/), [Tamagui](https://tamagui.dev/), [unistyles](https://unistyl.es/), etc.
 */

import '@/global.css';

import { Platform } from 'react-native';

export const Colors = {
  light: {
    text: '#0E1A24',
    background: '#ffffff',
    backgroundElement: '#F1F5F8',
    backgroundSelected: '#E1E8EE',
    textSecondary: '#5C6975',
    backgroundSubtle: '#F8FAFC',
    border: '#E1E8EE',
    accent: '#0A78B8', // bleu Idem-eau, assombri pour rester lisible en texte sur fond blanc
    danger: '#CE2C31',
    success: '#218358',
  },
  dark: {
    text: '#F2F6F9',
    background: '#0D1319',
    backgroundElement: '#18212A',
    backgroundSelected: '#26323D',
    textSecondary: '#9FAEBB',
    backgroundSubtle: '#121A21',
    border: '#26323D',
    accent: '#45B4EE',
    danger: '#FF9592',
    success: '#3DD68C',
  },
} as const;

export type ThemeColor = keyof typeof Colors.light & keyof typeof Colors.dark;

export const Fonts = Platform.select({
  ios: {
    /** iOS `UIFontDescriptorSystemDesignDefault` */
    sans: 'system-ui',
    /** iOS `UIFontDescriptorSystemDesignSerif` */
    serif: 'ui-serif',
    /** iOS `UIFontDescriptorSystemDesignRounded` */
    rounded: 'ui-rounded',
    /** iOS `UIFontDescriptorSystemDesignMonospaced` */
    mono: 'ui-monospace',
  },
  default: {
    sans: 'normal',
    serif: 'serif',
    rounded: 'normal',
    mono: 'monospace',
  },
  web: {
    sans: 'var(--font-display)',
    serif: 'var(--font-serif)',
    rounded: 'var(--font-rounded)',
    mono: 'var(--font-mono)',
  },
});

export const Spacing = {
  half: 2,
  one: 4,
  two: 8,
  three: 16,
  four: 24,
  five: 32,
  six: 64,
} as const;

export const BottomTabInset = Platform.select({ ios: 50, android: 80 }) ?? 0;
export const MaxContentWidth = 800;
