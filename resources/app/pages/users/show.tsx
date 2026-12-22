import { DetailScreen, type DetailProps } from "@/components/staff/detail";
import { Disclosure } from "@/components/staff/disclosure";
import {
  DeleteAccount,
  type DeletionTarget,
} from "@/components/staff/delete-account";
import { buttonVariants } from "@/components/ui/button";
import { Link } from "@inertiajs/react";

export default function UserDetail(
  props: DetailProps & {
    contact_url: string | null;
    deletion: DeletionTarget | null;
    deletion_request_url: string | null;
  },
) {
  return (
    <DetailScreen
      {...props}
      actions={
        <>
          {props.actions}
          {props.contact_url && <Disclosure url={props.contact_url} contact />}
          {props.deletion && (
            <DeleteAccount key={props.deletion.url} target={props.deletion} />
          )}
          {props.deletion_request_url && (
            <Link
              className={buttonVariants()}
              href={props.deletion_request_url}
            >
              View deletion request
            </Link>
          )}
        </>
      }
    />
  );
}
