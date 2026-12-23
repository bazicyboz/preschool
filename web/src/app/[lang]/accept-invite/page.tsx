import { Suspense } from "react";
import { SetPasswordForm } from "@/components/SetPasswordForm";

export default function Page() {
  return (
    <Suspense>
      <SetPasswordForm mode="invite" />
    </Suspense>
  );
}
