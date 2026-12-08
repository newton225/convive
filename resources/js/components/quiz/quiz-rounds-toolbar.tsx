import { ChevronsDownUp, ChevronsUpDown } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { QuizRoundsDisplay } from '@/hooks/use-quiz-rounds-display';
import { useTranslation } from '@/hooks/use-translation';

/**
 * Deployer ou reduire les manches, et les preferences d'affichage.
 */
export function QuizRoundsToolbar({ display }: { display: QuizRoundsDisplay }) {
    const { t } = useTranslation();

    return (
        <div
            className="flex flex-wrap items-center gap-x-4 gap-y-2"
            data-test="quiz-rounds-toolbar"
        >
            <Button
                variant="outline"
                size="sm"
                onClick={display.expandAll}
                data-test="quiz-rounds-expand"
            >
                <ChevronsUpDown />
                {t('quiz.editor.display.expand_all')}
            </Button>
            <Button
                variant="outline"
                size="sm"
                onClick={display.collapseAll}
                data-test="quiz-rounds-collapse"
            >
                <ChevronsDownUp />
                {t('quiz.editor.display.collapse_all')}
            </Button>
            <div className="flex items-center gap-2">
                <Checkbox
                    id="quiz-rounds-single"
                    checked={display.single}
                    onCheckedChange={(checked) =>
                        display.setSingle(checked === true)
                    }
                />
                <Label htmlFor="quiz-rounds-single">
                    {t('quiz.editor.display.single')}
                </Label>
            </div>
            <div className="flex items-center gap-2">
                <Label htmlFor="quiz-rounds-start">
                    {t('quiz.editor.display.start')}
                </Label>
                <Select
                    value={display.startOpen ? 'open' : 'closed'}
                    onValueChange={(value) =>
                        display.setStartOpen(value === 'open')
                    }
                    disabled={display.single}
                >
                    <SelectTrigger id="quiz-rounds-start" className="w-40">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="open">
                            {t('quiz.editor.display.start_open')}
                        </SelectItem>
                        <SelectItem value="closed">
                            {t('quiz.editor.display.start_closed')}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
        </div>
    );
}
