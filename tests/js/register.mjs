// Lets Node's test runner load the frontend's TypeScript modules, which import siblings without an extension.
import { registerHooks } from 'node:module';

registerHooks({
    resolve(specifier, context, next) {
        try {
            return next(specifier, context);
        } catch (error) {
            if (!specifier.startsWith('.')) throw error;
            return next(`${specifier}.ts`, context);
        }
    },
});
