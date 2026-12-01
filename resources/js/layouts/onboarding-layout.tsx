import { ReactNode } from 'react';
import { Cat } from 'lucide-react';
import { TermsAndPoliciesModal } from '@/components/terms-and-policies-modal';
import { useThemeTemplate } from '@/hooks/use-theme-template';

interface Props {
    children: ReactNode;
    currentStep: 1 | 2 | 3;
    ekycEnabled?: boolean;
}

export default function OnboardingLayout({ children, currentStep, ekycEnabled = true }: Props) {
    const theme = useThemeTemplate();
    const totalSteps = ekycEnabled ? 3 : 2;
    const effectiveDisplayStep = !ekycEnabled && currentStep > 1 ? currentStep - 1 : currentStep;

    const activeStepClass = `${theme.primaryButton} font-semibold ring-2 ${theme.ringColor}`;
    const completedStepClass = `${theme.accentBg} ${theme.accentText} border border-current/20 font-medium`;

    return (
        <div className="min-h-dvh w-full overflow-x-clip bg-[#FDFCF7] flex flex-col justify-between selection:bg-[#FFF78D] selection:text-[#283F24]">
            {/* Dynamic Fullscreen Header with Centered Step Progress */}
            <header className="border-b border-gray-200/80 bg-white/95 backdrop-blur-md sticky top-0 z-50 shadow-xs w-full">
                <div className="w-full px-4 sm:px-6 lg:px-8 py-3 flex items-center justify-center">
                    {/* Dynamic Progress Indicator */}
                    <div className="hidden md:flex items-center justify-center space-x-2 text-xs font-medium">
                        {ekycEnabled && (
                            <>
                                {/* Step 1: eKYC Verification */}
                                <div className={`px-3.5 py-1.5 rounded-full flex items-center gap-2 transition-all ${
                                    currentStep === 1 
                                        ? activeStepClass
                                        : currentStep > 1 
                                            ? completedStepClass
                                            : 'bg-gray-100 text-gray-500'
                                }`}>
                                    <span className={`w-4 h-4 rounded-full flex items-center justify-center text-[10px] font-bold ${
                                        currentStep === 1 ? 'bg-white/20 text-white' : 'bg-black/10 text-current'
                                    }`}>1</span>
                                    <span>eKYC Verification</span>
                                </div>

                                <span className="text-gray-400 font-bold">→</span>
                            </>
                        )}

                        {/* Personal Info Step */}
                        <div className={`px-3.5 py-1.5 rounded-full flex items-center gap-2 transition-all ${
                            currentStep === 2 
                                ? activeStepClass
                                : currentStep > 2 
                                    ? completedStepClass
                                    : 'bg-gray-100 text-gray-500'
                        }`}>
                            <span className={`w-4 h-4 rounded-full flex items-center justify-center text-[10px] font-bold ${
                                currentStep === 2 ? 'bg-white/20 text-white' : currentStep > 2 ? 'bg-black/10 text-current' : 'bg-gray-200 text-gray-500'
                            }`}>{ekycEnabled ? '2' : '1'}</span>
                            <span>Personal Info</span>
                        </div>

                        <span className="text-gray-400 font-bold">→</span>

                        {/* Lifestyle Quiz Step */}
                        <div className={`px-3.5 py-1.5 rounded-full flex items-center gap-2 transition-all ${
                            currentStep === 3 
                                ? activeStepClass
                                : 'bg-gray-100 text-gray-500'
                        }`}>
                            <span className={`w-4 h-4 rounded-full flex items-center justify-center text-[10px] font-bold ${
                                currentStep === 3 ? 'bg-white/20 text-white' : 'bg-gray-200 text-gray-500'
                            }`}>{ekycEnabled ? '3' : '2'}</span>
                            <span>Lifestyle Quiz</span>
                        </div>
                    </div>

                    {/* Mobile Step Badge */}
                    <div className={`md:hidden flex items-center gap-1.5 px-3.5 py-1 rounded-full ${theme.primaryButton} text-xs font-semibold shadow-xs`}>
                        <span>Step {effectiveDisplayStep} of {totalSteps}</span>
                    </div>
                </div>
            </header>

            {/* Main Content Area - Full-screen dynamic adjustable */}
            <main className="flex-1 w-full px-4 sm:px-6 lg:px-8 py-6 max-w-5xl mx-auto flex flex-col justify-start">
                {children}
            </main>

            {/* Minimal Fullscreen Footer */}
            <footer className="border-t border-[#467235]/10 bg-white/60 py-4 text-center text-xs text-gray-500">
                <div className="flex flex-col sm:flex-row items-center justify-center gap-2 sm:gap-4">
                    <div className="flex items-center justify-center gap-1.5">
                        <span>FurFect Match &copy; {new Date().getFullYear()} &bull; Virac Animal Shelter Adoption System</span>
                        <Cat className="h-3.5 w-3.5 text-[#467235] fill-[#FFBF00] inline" />
                    </div>
                    <span className="hidden sm:inline text-gray-300">&bull;</span>
                    <TermsAndPoliciesModal
                        trigger={
                            <button type="button" className="text-[#467235] hover:underline font-medium cursor-pointer">
                                Terms and Agreements
                            </button>
                        }
                    />
                </div>
            </footer>
        </div>
    );
}
